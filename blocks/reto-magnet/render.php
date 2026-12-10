<?php
/**
 * Block: magnet/reto-magnet
 * Magnet People v2 — Takariwa Studio
 *
 * Campos ACF (editables por mes):
 *   rm_eyebrow  — text (ej. "Reto Magnet de diciembre")
 *   rm_title    — text (ej. "Lo que este año me enseñó")
 *   rm_intro    — textarea
 *   rm_bg_color — color_picker (opcional; vacío = gradiente azul cielo Magnet)
 *   rm_bg_image — image (return: id, opcional)
 */

$args = [
    'id'    => !empty($block['anchor']) ? $block['anchor'] : 'reto-magnet-' . ($block['id'] ?? 'main'),
    'class' => isset($block['className']) ? $block['className'] : '',
];

$eyebrow  = get_field('rm_eyebrow');
$title    = get_field('rm_title');
$intro    = get_field('rm_intro');
$bg_color = get_field('rm_bg_color');
$bg_image = get_field('rm_bg_image');

if ($eyebrow !== null && $eyebrow !== '') {
    $args['eyebrow'] = $eyebrow;
}
if ($title !== null && $title !== '') {
    $args['title'] = $title;
}
if ($intro !== null && $intro !== '') {
    $args['intro'] = $intro;
}
if ($bg_color) {
    $args['bg_color'] = $bg_color;
}
if ($bg_image) {
    $args['bg_image'] = (int) $bg_image;
}

magnet_render_reto_magnet($args);
