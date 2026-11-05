(() => {
  'use strict';
  document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-mt-support-action]');
    if (!link) return;
    document.dispatchEvent(new CustomEvent('mt:intelligence-event', {
      detail: {
        name: 'support_checkout_opened',
        metadata: {
          path: window.location.pathname,
          status: link.dataset.mtSupportAction || 'support',
          target: link.href
        }
      }
    }));
  });
})();
