(() => {
  'use strict';
  const bind = (selector, statusSelector, configName, action, sending, success) => {
    document.querySelectorAll(selector).forEach((form) => {
      const status = form.querySelector(statusSelector);
      const submit = form.querySelector('[type="submit"]');
      if (!status || !submit) return;
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const config = window[configName] || {};
        if (!config.ajaxUrl) return;
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        status.classList.remove('is-success');
        status.textContent = sending;
        const payload = new FormData(form);
        payload.append('action', action);
        payload.append('nonce', config.nonce || '');
        payload.append('issued_at', String(config.issuedAt || ''));
        payload.append('proof', config.proof || '');
        try {
          const response = await fetch(config.ajaxUrl, { method: 'POST', body: payload, credentials: 'same-origin' });
          const result = await response.json();
          status.textContent = result?.data?.message || (result?.success ? success : 'Please review the form and try again.');
          status.classList.toggle('is-success', Boolean(result?.success));
          if (result?.success) form.reset();
        } catch (_) {
          status.textContent = 'We could not send this just now. Please try again.';
        } finally {
          submit.disabled = false;
          form.removeAttribute('aria-busy');
        }
      });
    });
  };

  bind('[data-mt-contact-form]', '[data-mt-contact-status]', 'MirrorTalkContact', 'mirrortalk_contact_submit', 'Sending your message…', 'Thank you. Your message has been sent.');
  bind('[data-mt-guest-form]', '[data-mt-guest-status]', 'MirrorTalkGuest', 'mirrortalk_guest_submit', 'Sending your proposal…', 'Thank you. Your guest proposal has been sent.');
})();
