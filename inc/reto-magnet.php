<?php
/**
 * Reto Magnet — Backend nativo de WordPress
 * Magnet People v2 — Takariwa Studio
 *
 * - CPT `magnet_reto_entry` para guardar cada respuesta en WP Admin
 * - Subpágina de Configuración (correos destinatarios, asunto, copia de confirmación)
 * - Exportación a CSV (UTF-8 con BOM para Excel)
 * - Endpoint AJAX nativo (`magnet_reto_submit`) con nonce, honeypot, rate limit y wp_mail()
 * - Shortcode `[reto_magnet]` reutilizando el mismo render que el bloque ACF
 */

if (!defined('ABSPATH')) {
    exit;
}

// ── Custom Post Type: Respuestas Reto Magnet ──

add_action('init', function () {
    register_post_type('magnet_reto_entry', [
        'labels' => [
            'name'               => 'Respuestas Reto Magnet',
            'singular_name'      => 'Respuesta Reto Magnet',
            'menu_name'          => 'Reto Magnet',
            'all_items'          => 'Respuestas',
            'view_item'          => 'Ver respuesta',
            'search_items'       => 'Buscar respuestas',
            'not_found'          => 'Aún no hay respuestas registradas.',
            'not_found_in_trash' => 'No hay respuestas en la papelera.',
        ],
        'public'              => false,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'menu_position'       => 26,
        'menu_icon'           => 'dashicons-megaphone',
        'supports'            => ['title'],
        'capability_type'     => 'post',
        'map_meta_cap'        => true,
        'capabilities'        => [
            'create_posts' => 'do_not_allow',
        ],
    ]);
});

// ── Columnas en WP Admin ──

add_filter('manage_magnet_reto_entry_posts_columns', function ($columns) {
    return [
        'cb'             => $columns['cb'] ?? '<input type="checkbox" />',
        'title'          => 'Participante',
        'reto_email'     => 'Correo',
        'reto_profile'   => 'Industria / Rol',
        'reto_platforms' => 'Plataformas',
        'reto_visual'    => 'Visual',
        'date'           => 'Fecha',
    ];
});

add_action('manage_magnet_reto_entry_posts_custom_column', function ($column, $post_id) {
    switch ($column) {
        case 'reto_email':
            $email = get_post_meta($post_id, '_reto_email', true);
            $ig    = get_post_meta($post_id, '_reto_instagram', true);
            echo $email ? '<a href="mailto:' . esc_attr($email) . '">' . esc_html($email) . '</a>' : '—';
            if ($ig) {
                echo '<br><small style="color:#666;">' . esc_html($ig) . '</small>';
            }
            break;

        case 'reto_profile':
            $ind = get_post_meta($post_id, '_reto_industria', true);
            $rol = get_post_meta($post_id, '_reto_rol', true);
            echo esc_html(trim($ind . ($ind && $rol ? ' · ' : '') . $rol) ?: '—');
            break;

        case 'reto_platforms':
            $plats = get_post_meta($post_id, '_reto_q7_plataformas', true);
            $otra  = get_post_meta($post_id, '_reto_q7_otra', true);
            echo esc_html($plats ?: '—');
            if ($otra) {
                echo '<br><small style="color:#666;">Otra: ' . esc_html($otra) . '</small>';
            }
            break;

        case 'reto_visual':
            $tipo = get_post_meta($post_id, '_reto_q6_tipo', true);
            echo esc_html($tipo ?: '—');
            break;
    }
}, 10, 2);

// ── Metabox de detalle de la respuesta ──

add_action('add_meta_boxes', function () {
    add_meta_box(
        'magnet_reto_entry_details',
        'Respuestas — Reto Magnet',
        'magnet_reto_render_metabox',
        'magnet_reto_entry',
        'normal',
        'high'
    );
});

function magnet_reto_render_metabox($post) {
    $m = fn($key) => get_post_meta($post->ID, '_reto_' . $key, true);

    $rows = [
        'Nombre completo'                      => $m('nombre'),
        'Correo electrónico'                   => $m('email'),
        'Instagram'                            => $m('instagram') ?: '—',
        'Industria'                            => $m('industria'),
        'Rol'                                  => $m('rol'),
        '1. Enseñanza principal'               => $m('q1'),
        '2. Momento / historia'                => $m('q2'),
        '3. Reflexión personal (opcional)'     => $m('q3') ?: '—',
        '4a. Cambio — Antes yo…'               => $m('q4_antes'),
        '4b. Cambio — Ahora yo…'               => $m('q4_ahora'),
        '5. Valor y consejo para la audiencia' => $m('q5'),
        '6. Tipo de visual'                    => $m('q6_tipo'),
        '6a. Descripción del visual'           => $m('q6_desc') ?: '—',
        '6b. Enlace al visual'                 => $m('q6_link') ?: '—',
        '7. Plataforma(s)'                     => $m('q7_plataformas'),
        '7a. Otra plataforma'                  => $m('q7_otra') ?: '—',
    ];

    echo '<table class="widefat striped" style="border:0;"><tbody>';
    foreach ($rows as $label => $value) {
        echo '<tr>';
        echo '<th style="width:240px;font-weight:600;vertical-align:top;">' . esc_html($label) . '</th>';
        echo '<td style="white-space:pre-wrap;">';
        if ($label === 'Correo electrónico' && is_email($value)) {
            echo '<a href="mailto:' . esc_attr($value) . '">' . esc_html($value) . '</a>';
        } elseif ($label === '6b. Enlace al visual' && filter_var($value, FILTER_VALIDATE_URL)) {
            echo '<a href="' . esc_url($value) . '" target="_blank" rel="noopener noreferrer">' . esc_html($value) . '</a>';
        } else {
            echo esc_html($value);
        }
        echo '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}

// ── Botón "Exportar CSV" en el listado de respuestas ──

add_action('manage_posts_extra_tablenav', function ($which) {
    global $typenow;
    if ($which !== 'top' || $typenow !== 'magnet_reto_entry' || !current_user_can('manage_options')) {
        return;
    }
    $url = wp_nonce_url(admin_url('admin-post.php?action=magnet_reto_export_csv'), 'magnet_reto_export_csv');
    echo '<div class="alignleft actions"><a href="' . esc_url($url) . '" class="button button-secondary">Exportar CSV</a></div>';
});

add_action('admin_post_magnet_reto_export_csv', function () {
    if (!current_user_can('manage_options')) {
        wp_die('No tienes permisos para exportar respuestas.');
    }
    check_admin_referer('magnet_reto_export_csv');

    $entries = get_posts([
        'post_type'      => 'magnet_reto_entry',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reto-magnet-' . gmdate('Y-m-d') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // BOM UTF-8 para que Excel abra acentos y ñ correctamente
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Fecha',
        'Nombre',
        'Correo',
        'Instagram',
        'Industria',
        'Rol',
        '1. Enseñanza principal',
        '2. Momento / historia',
        '3. Reflexión personal',
        '4. Antes yo',
        '4. Ahora yo',
        '5. Valor y consejo',
        '6. Tipo de visual',
        '6. Descripción visual',
        '6. Enlace visual',
        '7. Plataformas',
        '7. Otra plataforma',
    ]);

    foreach ($entries as $entry) {
        $m = fn($key) => get_post_meta($entry->ID, '_reto_' . $key, true);
        fputcsv($out, [
            get_the_date('Y-m-d H:i', $entry),
            $m('nombre'),
            $m('email'),
            $m('instagram'),
            $m('industria'),
            $m('rol'),
            $m('q1'),
            $m('q2'),
            $m('q3'),
            $m('q4_antes'),
            $m('q4_ahora'),
            $m('q5'),
            $m('q6_tipo'),
            $m('q6_desc'),
            $m('q6_link'),
            $m('q7_plataformas'),
            $m('q7_otra'),
        ]);
    }

    fclose($out);
    exit;
});

// ── Subpágina de Configuración (correos destinatarios, asunto, confirmación) ──

function magnet_reto_get_settings() {
    $defaults = [
        'recipients' => get_option('admin_email'),
        'subject'    => 'Reto Magnet — Nueva respuesta',
        'send_copy'  => 1,
    ];
    $saved = get_option('magnet_reto_settings', []);
    return wp_parse_args(is_array($saved) ? $saved : [], $defaults);
}

add_action('admin_menu', function () {
    add_submenu_page(
        'edit.php?post_type=magnet_reto_entry',
        'Configuración — Reto Magnet',
        'Configuración',
        'manage_options',
        'magnet-reto-settings',
        'magnet_reto_render_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('magnet_reto_settings_group', 'magnet_reto_settings', [
        'sanitize_callback' => function ($input) {
            $raw_recipients = sanitize_textarea_field($input['recipients'] ?? '');
            $parts          = preg_split('/[\s,;]+/', $raw_recipients, -1, PREG_SPLIT_NO_EMPTY);
            $valid_emails   = array_values(array_unique(array_filter($parts, 'is_email')));

            return [
                'recipients' => $valid_emails ? implode(', ', $valid_emails) : get_option('admin_email'),
                'subject'    => sanitize_text_field($input['subject'] ?? 'Reto Magnet — Nueva respuesta'),
                'send_copy'  => !empty($input['send_copy']) ? 1 : 0,
            ];
        },
    ]);
});

function magnet_reto_render_settings_page() {
    $settings = magnet_reto_get_settings();
    ?>
    <div class="wrap">
        <h1>Configuración — Reto Magnet</h1>
        <p>El formulario funciona de forma 100% nativa en WordPress: guarda cada respuesta en <strong>Reto Magnet → Respuestas</strong> y envía notificación por correo vía <code>wp_mail()</code>.</p>

        <form method="post" action="options.php">
            <?php settings_fields('magnet_reto_settings_group'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="magnet_reto_recipients">Correos destinatarios</label></th>
                    <td>
                        <textarea name="magnet_reto_settings[recipients]" id="magnet_reto_recipients" rows="3" class="large-text"><?php echo esc_textarea($settings['recipients']); ?></textarea>
                        <p class="description">Uno o varios correos separados por coma o salto de línea. Si se deja vacío, se usará el correo administrador de WordPress (<code><?php echo esc_html(get_option('admin_email')); ?></code>).</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="magnet_reto_subject">Asunto del correo</label></th>
                    <td>
                        <input type="text" name="magnet_reto_settings[subject]" id="magnet_reto_subject" value="<?php echo esc_attr($settings['subject']); ?>" class="regular-text" />
                        <p class="description">Puedes actualizarlo cada mes si deseas incluir el nombre del reto.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Confirmación al participante</th>
                    <td>
                        <label>
                            <input type="checkbox" name="magnet_reto_settings[send_copy]" value="1" <?php checked(1, (int) $settings['send_copy']); ?> />
                            Enviar un correo automático de confirmación al participante cuando envíe sus respuestas.
                        </label>
                    </td>
                </tr>
            </table>
            <?php submit_button('Guardar configuración'); ?>
        </form>
    </div>
    <?php
}

// ── Endpoint AJAX nativo: magnet_reto_submit ──

add_action('wp_ajax_magnet_reto_submit', 'magnet_reto_handle_submit');
add_action('wp_ajax_nopriv_magnet_reto_submit', 'magnet_reto_handle_submit');

function magnet_reto_handle_submit() {
    if (!check_ajax_referer('magnet_reto_submit', 'nonce', false)) {
        wp_send_json_error(['message' => 'Tu sesión expiró. Recarga la página e intenta de nuevo.'], 403);
    }

    // Honeypot antispam: si un bot llena este campo oculto, respondemos éxito silencioso
    if (!empty($_POST['botcheck'])) {
        wp_send_json_success(['message' => '¡Recibimos tus respuestas!']);
    }

    // Rate limit básico por IP (máx. 5 envíos cada 10 minutos)
    $ip       = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rate_key = 'magnet_reto_rl_' . md5($ip);
    $attempts = (int) get_transient($rate_key);
    if ($attempts >= 5) {
        wp_send_json_error(['message' => 'Has enviado varias respuestas seguidas. Espera unos minutos antes de volver a intentar.'], 429);
    }

    // Sanitizar campos
    $nombre      = sanitize_text_field(wp_unslash($_POST['nombre'] ?? ''));
    $email       = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $instagram   = sanitize_text_field(wp_unslash($_POST['instagram'] ?? ''));
    $industria   = sanitize_text_field(wp_unslash($_POST['industria'] ?? ''));
    $rol         = sanitize_text_field(wp_unslash($_POST['rol'] ?? ''));
    $q1          = sanitize_textarea_field(wp_unslash($_POST['q1'] ?? ''));
    $q2          = sanitize_textarea_field(wp_unslash($_POST['q2'] ?? ''));
    $q3          = sanitize_textarea_field(wp_unslash($_POST['q3'] ?? ''));
    $q4_antes    = sanitize_textarea_field(wp_unslash($_POST['q4_antes'] ?? ''));
    $q4_ahora    = sanitize_textarea_field(wp_unslash($_POST['q4_ahora'] ?? ''));
    $q5          = sanitize_textarea_field(wp_unslash($_POST['q5'] ?? ''));
    $q6_tipo     = sanitize_text_field(wp_unslash($_POST['q6_tipo'] ?? ''));
    $q6_desc     = sanitize_textarea_field(wp_unslash($_POST['q6_desc'] ?? ''));
    $q6_link_raw = trim(wp_unslash($_POST['q6_link'] ?? ''));
    $q6_link     = $q6_link_raw ? esc_url_raw($q6_link_raw) : '';

    $raw_platforms = isset($_POST['q7_plataformas']) ? (array) wp_unslash($_POST['q7_plataformas']) : [];
    $platforms     = array_values(array_filter(array_map('sanitize_text_field', $raw_platforms)));
    $q7_otra       = sanitize_text_field(wp_unslash($_POST['q7_otra'] ?? ''));

    // Validación server-side
    if (!$nombre || !$email || !$industria || !$rol || !$q1 || !$q2 || !$q4_antes || !$q4_ahora || !$q5) {
        wp_send_json_error(['message' => 'Por favor completa todos los campos obligatorios marcados con *.'], 400);
    }

    if (!is_email($email)) {
        wp_send_json_error(['message' => 'Ingresa un correo electrónico válido.'], 400);
    }

    $allowed_visual = ['Tengo material visual', 'Sugieran uno que pueda crear'];
    if (!in_array($q6_tipo, $allowed_visual, true)) {
        $q6_tipo = 'Tengo material visual';
    }

    if ($q6_tipo === 'Tengo material visual' && !$q6_desc && !$q6_link) {
        wp_send_json_error([
            'message' => 'En la pregunta 6, describe tu foto/video, pega un enlace o selecciona «Sugieran uno que pueda crear».',
        ], 400);
    }

    if ($q6_link_raw && !filter_var($q6_link, FILTER_VALIDATE_URL)) {
        wp_send_json_error(['message' => 'El enlace de la pregunta 6 no parece una URL válida (incluye https://).'], 400);
    }

    if (empty($platforms)) {
        wp_send_json_error(['message' => 'En la pregunta 7, selecciona al menos una plataforma para tu contenido.'], 400);
    }

    if (in_array('Otra', $platforms, true) && !$q7_otra) {
        wp_send_json_error(['message' => 'Especifica cuál es la otra plataforma en la pregunta 7.'], 400);
    }

    $platforms_str = implode(', ', $platforms);

    // Guardar en WordPress (CPT)
    $entry_id = wp_insert_post([
        'post_type'   => 'magnet_reto_entry',
        'post_status' => 'publish',
        'post_title'  => $nombre . ' — ' . $industria,
        'post_author' => get_current_user_id() ?: 0,
    ], true);

    if (is_wp_error($entry_id)) {
        wp_send_json_error(['message' => 'No pudimos guardar tus respuestas. Intenta de nuevo en unos segundos.'], 500);
    }

    $meta = [
        'nombre'         => $nombre,
        'email'          => $email,
        'instagram'      => $instagram,
        'industria'      => $industria,
        'rol'            => $rol,
        'q1'             => $q1,
        'q2'             => $q2,
        'q3'             => $q3,
        'q4_antes'       => $q4_antes,
        'q4_ahora'       => $q4_ahora,
        'q5'             => $q5,
        'q6_tipo'        => $q6_tipo,
        'q6_desc'        => $q6_desc,
        'q6_link'        => $q6_link,
        'q7_plataformas' => $platforms_str,
        'q7_otra'        => $q7_otra,
    ];

    foreach ($meta as $k => $v) {
        update_post_meta($entry_id, '_reto_' . $k, $v);
    }

    set_transient($rate_key, $attempts + 1, 10 * MINUTE_IN_SECONDS);

    // Enviar notificación por correo vía wp_mail()
    $settings   = magnet_reto_get_settings();
    $recipients = array_values(array_filter(
        preg_split('/[\s,;]+/', $settings['recipients'], -1, PREG_SPLIT_NO_EMPTY),
        'is_email'
    ));
    if (empty($recipients)) {
        $recipients = [get_option('admin_email')];
    }

    $subject = sprintf('%s — %s', $settings['subject'], $nombre);
    $body    = magnet_reto_build_admin_email($meta, $entry_id);
    $headers = [
        'Content-Type: text/html; charset=UTF-8',
        'Reply-To: ' . $nombre . ' <' . $email . '>',
    ];

    wp_mail($recipients, $subject, $body, $headers);

    // Correo opcional de confirmación al participante
    if (!empty($settings['send_copy'])) {
        $user_subject = '¡Recibimos tus respuestas! — Reto Magnet';
        $user_body    = magnet_reto_build_user_email($nombre);
        wp_mail($email, $user_subject, $user_body, ['Content-Type: text/html; charset=UTF-8']);
    }

    wp_send_json_success([
        'message'  => '¡Recibimos tus respuestas!',
        'entry_id' => $entry_id,
    ]);
}

function magnet_reto_build_admin_email($m, $entry_id) {
    $row = function ($label, $value, $is_url = false) {
        if ($value === '' || $value === null) {
            $display = '<span style="color:#8c8c8c;">—</span>';
        } elseif ($is_url) {
            $display = '<a href="' . esc_url($value) . '" style="color:#e31e24;">' . esc_html($value) . '</a>';
        } else {
            $display = nl2br(esc_html($value));
        }

        return '<tr>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #eceff2;font-weight:700;color:#1a1a1a;width:220px;vertical-align:top;">' . esc_html($label) . '</td>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #eceff2;color:#333333;vertical-align:top;">' . $display . '</td>'
            . '</tr>';
    };

    $admin_link = admin_url('post.php?post=' . (int) $entry_id . '&action=edit');

    $html  = '<div style="font-family:\'Nunito Sans\',Inter,Arial,sans-serif;max-width:680px;margin:0 auto;color:#1a1a1a;">';
    $html .= '<div style="background:#d8e7f3;padding:24px 28px;border-radius:20px 20px 0 0;">';
    $html .= '<p style="margin:0 0 6px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#e31e24;">Reto Magnet</p>';
    $html .= '<h2 style="margin:0;font-size:22px;color:#1a1a1a;">Nueva respuesta de ' . esc_html($m['nombre']) . '</h2>';
    $html .= '</div>';
    $html .= '<div style="background:#ffffff;border:1px solid #e2e6ea;border-top:0;border-radius:0 0 20px 20px;padding:16px 20px 24px;">';
    $html .= '<table style="width:100%;border-collapse:collapse;font-size:14px;line-height:1.55;">';
    $html .= $row('Nombre', $m['nombre']);
    $html .= $row('Correo', $m['email']);
    $html .= $row('Instagram', $m['instagram']);
    $html .= $row('Industria', $m['industria']);
    $html .= $row('Rol', $m['rol']);
    $html .= $row('1. Enseñanza principal', $m['q1']);
    $html .= $row('2. Momento / historia', $m['q2']);
    $html .= $row('3. Reflexión personal', $m['q3']);
    $html .= $row('4. Antes yo…', $m['q4_antes']);
    $html .= $row('4. Ahora yo…', $m['q4_ahora']);
    $html .= $row('5. Valor y consejo', $m['q5']);
    $html .= $row('6. Tipo de visual', $m['q6_tipo']);
    $html .= $row('6. Descripción visual', $m['q6_desc']);
    $html .= $row('6. Enlace visual', $m['q6_link'], true);
    $html .= $row('7. Plataformas', $m['q7_plataformas']);
    if (!empty($m['q7_otra'])) {
        $html .= $row('7. Otra plataforma', $m['q7_otra']);
    }
    $html .= '</table>';
    $html .= '<p style="margin:20px 0 0;font-size:13px;"><a href="' . esc_url($admin_link) . '" style="display:inline-block;background:#1a1a1a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:9999px;font-weight:700;">Ver en WordPress Admin</a></p>';
    $html .= '</div></div>';

    return $html;
}

function magnet_reto_build_user_email($nombre) {
    $first = explode(' ', trim($nombre))[0] ?: $nombre;

    $html  = '<div style="font-family:\'Nunito Sans\',Inter,Arial,sans-serif;max-width:600px;margin:0 auto;color:#1a1a1a;">';
    $html .= '<div style="background:#d8e7f3;padding:28px;border-radius:20px;text-align:center;">';
    $html .= '<p style="margin:0 0 8px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#e31e24;">Reto Magnet</p>';
    $html .= '<h2 style="margin:0 0 14px;font-size:24px;color:#1a1a1a;">¡Recibimos tus respuestas, ' . esc_html($first) . '!</h2>';
    $html .= '<p style="margin:0;font-size:15px;line-height:1.6;color:#5a5a5a;">';
    $html .= 'Gracias por sumarte al Reto Magnet. Pronto te enviaremos a este correo tu borrador de post listo para copiar y la sugerencia de visual para que lo revises y lo publiques en tus redes.';
    $html .= '</p>';
    $html .= '</div>';
    $html .= '<p style="margin:16px 0 0;font-size:12px;color:#8c8c8c;text-align:center;">Magnet People</p>';
    $html .= '</div>';

    return $html;
}

// ── Render compartido (Bloque ACF + Shortcode) ──

function magnet_render_reto_magnet($args = []) {
    $defaults = [
        'id'       => 'mp-reto-magnet',
        'class'    => '',
        'eyebrow'  => 'Reto Magnet',
        'title'    => '',
        'intro'    => '',
        'bg_color' => '',
        'bg_image' => 0,
    ];
    $a = wp_parse_args($args, $defaults);

    $band_style = '';
    if (!empty($a['bg_color'])) {
        $band_style .= 'background: ' . esc_attr($a['bg_color']) . ';';
    }
    if (!empty($a['bg_image'])) {
        $bg_url = wp_get_attachment_image_url((int) $a['bg_image'], 'full');
        if ($bg_url) {
            $band_style .= ' background-image: url(' . esc_url($bg_url) . '); background-size: cover; background-position: center;';
        }
    }

    // Pre-rellenar nombre y correo si el miembro ya inició sesión en WordPress
    $prefill_name  = '';
    $prefill_email = '';
    if (is_user_logged_in()) {
        $user          = wp_get_current_user();
        $prefill_name  = trim($user->display_name ?: $user->first_name);
        $prefill_email = $user->user_email;
    }

    $uid = sanitize_html_class($a['id']);
    ?>
    <section class="mp-reto<?php echo $a['class'] ? ' ' . esc_attr($a['class']) : ''; ?>" id="<?php echo esc_attr($uid); ?>" data-mp-reto>
      <?php if ($a['eyebrow'] || $a['title'] || $a['intro']) : ?>
      <header class="mp-reto__header">
        <?php if ($a['eyebrow']) : ?>
          <span class="mp-reto__eyebrow"><?php echo esc_html($a['eyebrow']); ?></span>
        <?php endif; ?>
        <?php if ($a['title']) : ?>
          <h1 class="mp-reto__title"><?php echo esc_html($a['title']); ?></h1>
        <?php endif; ?>
        <?php if ($a['intro']) : ?>
          <p class="mp-reto__intro"><?php echo nl2br(esc_html($a['intro'])); ?></p>
        <?php endif; ?>
      </header>
      <?php endif; ?>

      <div class="mp-reto__band"<?php echo $band_style ? ' style="' . esc_attr($band_style) . '"' : ''; ?>>
        <div class="mp-reto__card">
          <form class="mp-reto__form"
                data-mp-reto-form
                data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                data-nonce="<?php echo esc_attr(wp_create_nonce('magnet_reto_submit')); ?>"
                method="POST"
                novalidate>

            <!-- Honeypot antispam -->
            <input type="text" name="botcheck" value="" style="display:none;" tabindex="-1" autocomplete="off" aria-hidden="true" />

            <!-- Datos de contacto -->
            <p class="mp-reto__section-label">Tus datos</p>
            <div class="mp-reto__member-grid">
              <div class="mp-reto__field">
                <label class="mp-reto__label--sm" for="<?php echo esc_attr($uid); ?>_nombre">Nombre completo *</label>
                <input class="mp-reto__input mp-reto__input--pill" type="text" id="<?php echo esc_attr($uid); ?>_nombre" name="nombre"
                  value="<?php echo esc_attr($prefill_name); ?>" placeholder="Tu nombre" required />
              </div>

              <div class="mp-reto__field">
                <label class="mp-reto__label--sm" for="<?php echo esc_attr($uid); ?>_email">Correo electrónico *</label>
                <input class="mp-reto__input mp-reto__input--pill" type="email" id="<?php echo esc_attr($uid); ?>_email" name="email"
                  value="<?php echo esc_attr($prefill_email); ?>" placeholder="tu@correo.com" required />
              </div>

              <div class="mp-reto__field">
                <label class="mp-reto__label--sm" for="<?php echo esc_attr($uid); ?>_instagram">
                  Instagram <span class="mp-reto__badge-opt">Opcional</span>
                </label>
                <input class="mp-reto__input mp-reto__input--pill" type="text" id="<?php echo esc_attr($uid); ?>_instagram" name="instagram"
                  placeholder="@tuusuario" />
              </div>
            </div>

            <div class="mp-reto__member-grid mp-reto__member-grid--two">
              <div class="mp-reto__field">
                <label class="mp-reto__label--sm" for="<?php echo esc_attr($uid); ?>_industria">Industria *</label>
                <input class="mp-reto__input mp-reto__input--pill" type="text" id="<?php echo esc_attr($uid); ?>_industria" name="industria"
                  placeholder="Ej. Relaciones Públicas" required />
              </div>

              <div class="mp-reto__field">
                <label class="mp-reto__label--sm" for="<?php echo esc_attr($uid); ?>_rol">Rol *</label>
                <input class="mp-reto__input mp-reto__input--pill" type="text" id="<?php echo esc_attr($uid); ?>_rol" name="rol"
                  placeholder="Ej. CEO" required />
              </div>
            </div>

            <hr class="mp-reto__divider" />

            <!-- 7 Preguntas del reto -->
            <p class="mp-reto__section-label">Preguntas del reto</p>

            <div class="mp-reto__questions">
              <!-- Pregunta 1 -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">1</span>
                  <label class="mp-reto__label" for="<?php echo esc_attr($uid); ?>_q1">
                    ¿Cuál fue la enseñanza más importante que te dejó este año en tu área de expertise? *
                  </label>
                </div>
                <p class="mp-reto__hint">Escríbela en una oración, como se la dirías a un colega.</p>
                <div class="mp-reto__indented">
                  <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q1" name="q1" rows="2"
                    placeholder="Ej. Este año aprendí que una estrategia solo funciona si el equipo sabe qué hacer con ella."
                    required></textarea>
                </div>
              </div>

              <!-- Pregunta 2 -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">2</span>
                  <label class="mp-reto__label" for="<?php echo esc_attr($uid); ?>_q2">
                    ¿En qué momento se te hizo clara esa enseñanza? *
                  </label>
                </div>
                <p class="mp-reto__hint">
                  Cuéntanos qué pasó en dos o tres oraciones. Si recuerdas el mes, la actividad o algún detalle de la escena, inclúyelo.
                </p>
                <div class="mp-reto__indented">
                  <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q2" name="q2" rows="3"
                    placeholder="Cuéntanos la escena o el momento clave..." required></textarea>
                </div>
              </div>

              <!-- Pregunta 3 (Opcional) -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">3</span>
                  <label class="mp-reto__label" for="<?php echo esc_attr($uid); ?>_q3">
                    ¿Cómo te sentiste en ese momento y qué hizo que te importara tanto?
                    <span class="mp-reto__badge-opt">Opcional</span>
                  </label>
                </div>
                <p class="mp-reto__hint">Comparte hasta donde te sientas cómodo.</p>
                <div class="mp-reto__indented">
                  <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q3" name="q3" rows="3"
                    placeholder="Tu reflexión personal..."></textarea>
                </div>
              </div>

              <!-- Pregunta 4 -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">4</span>
                  <span class="mp-reto__label">
                    ¿Qué haces distinto hoy como profesional a raíz de esa experiencia? *
                  </span>
                </div>
                <p class="mp-reto__hint">Completa: «Antes yo __. Ahora yo __».</p>
                <div class="mp-reto__compare-grid">
                  <div class="mp-reto__compare-box">
                    <label class="mp-reto__compare-tag" for="<?php echo esc_attr($uid); ?>_q4_antes">Antes yo...</label>
                    <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q4_antes" name="q4_antes" rows="2"
                      placeholder="Ej. Explicaba el plan general y asumía que todos sabían cómo arrancar."
                      required></textarea>
                  </div>
                  <div class="mp-reto__compare-box mp-reto__compare-box--now">
                    <label class="mp-reto__compare-tag" for="<?php echo esc_attr($uid); ?>_q4_ahora">Ahora yo...</label>
                    <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q4_ahora" name="q4_ahora" rows="2"
                      placeholder="Ej. Cierro cada reunión con tres acuerdos: qué se hace primero, quién lo hace y para cuándo."
                      required></textarea>
                  </div>
                </div>
              </div>

              <!-- Pregunta 5 -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">5</span>
                  <label class="mp-reto__label" for="<?php echo esc_attr($uid); ?>_q5">
                    ¿A quién le serviría aprender esto y qué le recomendarías hacer esta semana? *
                  </label>
                </div>
                <p class="mp-reto__hint">Dale un consejo que pueda poner en práctica.</p>
                <div class="mp-reto__indented">
                  <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q5" name="q5" rows="3"
                    placeholder="Ej. A líderes que están cerrando el año con un plan para enero: pide al equipo que diga en voz alta cuál es el primer paso..."
                    required></textarea>
                </div>
              </div>

              <!-- Pregunta 6 -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">6</span>
                  <span class="mp-reto__label">
                    ¿Qué foto o video podría acompañar tu historia? *
                  </span>
                </div>
                <p class="mp-reto__hint">
                  Describe el material que tienes (o compártenos un enlace), aunque sea una foto de tu espacio de trabajo o un video corto. Si todavía no tienes visual, selecciona «Sugieran uno que pueda crear».
                </p>

                <div class="mp-reto__indented">
                  <div class="mp-reto__visual-toggle" role="radiogroup" aria-label="Tipo de visual">
                    <label class="mp-reto__radio-card">
                      <input type="radio" name="q6_tipo" value="Tengo material visual" checked />
                      <span class="mp-reto__radio-ui">Ya tengo foto o video</span>
                    </label>
                    <label class="mp-reto__radio-card">
                      <input type="radio" name="q6_tipo" value="Sugieran uno que pueda crear" />
                      <span class="mp-reto__radio-ui">Sugieran uno que pueda crear</span>
                    </label>
                  </div>

                  <div class="mp-reto__visual-own" data-mp-visual-own>
                    <textarea class="mp-reto__textarea" id="<?php echo esc_attr($uid); ?>_q6_desc" name="q6_desc" rows="2"
                      placeholder="Describe brevemente tu foto o video (ej. foto de mi libreta, video corto en mi estudio)..."></textarea>

                    <input class="mp-reto__input mp-reto__input--pill" type="url" id="<?php echo esc_attr($uid); ?>_q6_link"
                      name="q6_link"
                      placeholder="Enlace a tu foto o video (Drive, iCloud, Dropbox, WeTransfer — opcional)" />
                  </div>

                  <div class="mp-reto__suggest-note" data-mp-visual-suggest>
                    ¡Perfecto! Con tus respuestas te sugeriremos una idea concreta de foto o video corto que puedas crear fácilmente con tu celular.
                  </div>
                </div>
              </div>

              <!-- Pregunta 7: Plataforma -->
              <div class="mp-reto__field">
                <div class="mp-reto__q-head">
                  <span class="mp-reto__q-num">7</span>
                  <span class="mp-reto__label">
                    ¿Para qué plataforma(s) quieres este contenido? *
                  </span>
                </div>
                <p class="mp-reto__hint">
                  Selecciona una o varias opciones para adaptar el tono, formato y extensión del borrador.
                </p>

                <div class="mp-reto__indented">
                  <div class="mp-reto__platforms" role="group" aria-label="Plataformas">
                    <?php
                    $platforms = ['Instagram', 'LinkedIn', 'TikTok', 'Facebook', 'X / Threads', 'Otra'];
                    foreach ($platforms as $platform) :
                        $is_other = ($platform === 'Otra');
                    ?>
                      <label class="mp-reto__radio-card">
                        <input type="checkbox" name="q7_plataformas[]" value="<?php echo esc_attr($platform); ?>"<?php echo $is_other ? ' data-mp-platform-other' : ''; ?> />
                        <span class="mp-reto__radio-ui"><?php echo esc_html($platform); ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>

                  <input class="mp-reto__input mp-reto__input--pill" type="text" id="<?php echo esc_attr($uid); ?>_q7_otra" name="q7_otra"
                    data-mp-platform-other-input
                    placeholder="Especifica la otra plataforma (ej. YouTube Shorts, Newsletter...)"
                    style="display: none;" />
                </div>
              </div>
            </div>

            <div class="mp-reto__actions">
              <button type="submit" class="mp-reto__btn" data-mp-submit>
                Enviar mis respuestas
              </button>
              <p class="mp-reto__privacy">
                Tus respuestas se usarán únicamente para preparar tu borrador de post y dirección visual del Reto Magnet.
              </p>
              <div class="mp-reto__status" data-mp-status role="alert"></div>
            </div>
          </form>

          <!-- Estado de confirmación tras enviar -->
          <div class="mp-reto__success" data-mp-success>
            <div class="mp-reto__success-icon" aria-hidden="true">
              <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12"></polyline>
              </svg>
            </div>
            <h3>¡Recibimos tus respuestas!</h3>
            <p>
              Gracias por sumarte al Reto Magnet. Pronto te enviaremos a tu correo tu borrador
              de post listo para copiar y la sugerencia de visual para que lo publiques en tus redes.
            </p>
            <button type="button" class="mp-reto__btn mp-reto__btn--secondary" data-mp-reset>
              Enviar otra respuesta
            </button>
          </div>
        </div>
      </div>
    </section>
    <?php
}

// ── Shortcode: [reto_magnet] ──

add_shortcode('reto_magnet', function ($atts) {
    $atts = shortcode_atts([
        'eyebrow' => 'Reto Magnet',
        'title'   => '',
        'intro'   => '',
    ], $atts, 'reto_magnet');

    $style_path  = get_template_directory() . '/blocks/reto-magnet/style.css';
    $script_path = get_template_directory() . '/blocks/reto-magnet/script.js';
    $base_uri    = get_template_directory_uri() . '/blocks/reto-magnet/';

    wp_enqueue_style('magnet-reto-magnet', $base_uri . 'style.css', ['magnet-main'], file_exists($style_path) ? filemtime($style_path) : MAGNET_VERSION);
    wp_enqueue_script('magnet-reto-magnet', $base_uri . 'script.js', [], file_exists($script_path) ? filemtime($script_path) : MAGNET_VERSION, true);

    ob_start();
    magnet_render_reto_magnet($atts);
    return ob_get_clean();
});
