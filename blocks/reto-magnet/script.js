/**
 * Block: magnet/reto-magnet — Envío nativo vía admin-ajax.php
 * Magnet People v2 — Takariwa Studio
 */

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-mp-reto]').forEach((section) => {
    const form = section.querySelector('[data-mp-reto-form]');
    if (!form) return;

    const submitBtn  = form.querySelector('[data-mp-submit]');
    const statusBox  = form.querySelector('[data-mp-status]');
    const successBox = section.querySelector('[data-mp-success]');
    const resetBtn   = section.querySelector('[data-mp-reset]');

    const visualRadios      = form.querySelectorAll('input[name="q6_tipo"]');
    const visualOwnBox      = form.querySelector('[data-mp-visual-own]');
    const visualSuggestNote = form.querySelector('[data-mp-visual-suggest]');
    const visualDesc        = form.querySelector('textarea[name="q6_desc"]');
    const visualLink        = form.querySelector('input[name="q6_link"]');

    const platformChecks     = form.querySelectorAll('input[name="q7_plataformas[]"]');
    const platformOtherCheck = form.querySelector('[data-mp-platform-other]');
    const platformOtherInput = form.querySelector('[data-mp-platform-other-input]');

    const showError = (msg) => {
      statusBox.textContent = msg;
      statusBox.className = 'mp-reto__status is-error';
    };

    const clearError = () => {
      statusBox.textContent = '';
      statusBox.className = 'mp-reto__status';
    };

    // Toggle pregunta 6 (Tengo material visual vs. Sugieran uno)
    const syncVisualMode = () => {
      const selected  = form.querySelector('input[name="q6_tipo"]:checked')?.value;
      const isSuggest = selected === 'Sugieran uno que pueda crear';
      if (visualOwnBox) visualOwnBox.style.display = isSuggest ? 'none' : 'flex';
      if (visualSuggestNote) visualSuggestNote.classList.toggle('is-visible', isSuggest);
    };

    visualRadios.forEach((r) => r.addEventListener('change', syncVisualMode));
    syncVisualMode();

    // Toggle "Otra" en pregunta 7
    const syncPlatformOther = () => {
      const show = Boolean(platformOtherCheck && platformOtherCheck.checked);
      if (!platformOtherInput) return;
      platformOtherInput.style.display = show ? 'block' : 'none';
      platformOtherInput.required = show;
      if (!show) platformOtherInput.value = '';
    };

    if (platformOtherCheck) {
      platformOtherCheck.addEventListener('change', syncPlatformOther);
      syncPlatformOther();
    }

    // Envío nativo a WordPress (admin-ajax.php -> action: magnet_reto_submit)
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearError();

      if (!form.checkValidity()) {
        form.reportValidity();
        showError('Por favor completa los campos obligatorios marcados con *.');
        return;
      }

      const selectedVisual = form.querySelector('input[name="q6_tipo"]:checked')?.value;
      if (selectedVisual === 'Tengo material visual') {
        const hasDesc = visualDesc && visualDesc.value.trim().length > 0;
        const hasLink = visualLink && visualLink.value.trim().length > 0;
        if (!hasDesc && !hasLink) {
          showError('En la pregunta 6, describe tu foto/video, pega un enlace o selecciona «Sugieran uno que pueda crear».');
          visualDesc?.focus();
          return;
        }
      }

      const selectedPlatforms = Array.from(platformChecks).filter((c) => c.checked);
      if (selectedPlatforms.length === 0) {
        showError('En la pregunta 7, selecciona al menos una plataforma para tu contenido.');
        return;
      }

      submitBtn.disabled = true;
      const originalText = submitBtn.textContent;
      submitBtn.textContent = 'Enviando...';

      try {
        const body = new FormData(form);
        body.append('action', 'magnet_reto_submit');
        body.append('nonce', form.dataset.nonce || '');

        const res  = await fetch(form.dataset.ajaxUrl, {
          method: 'POST',
          body,
          credentials: 'same-origin',
        });
        const json = await res.json();

        if (!res.ok || !json.success) {
          throw new Error(json?.data?.message || 'No pudimos enviar tus respuestas. Intenta de nuevo en unos segundos.');
        }

        form.style.display = 'none';
        successBox?.classList.add('is-visible');
        section.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch (err) {
        showError(err.message || 'Hubo un problema de conexión al enviar el formulario. Intenta de nuevo en unos segundos.');
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
      }
    });

    resetBtn?.addEventListener('click', () => {
      form.reset();
      clearError();
      syncVisualMode();
      syncPlatformOther();
      successBox?.classList.remove('is-visible');
      form.style.display = '';
    });
  });
});
