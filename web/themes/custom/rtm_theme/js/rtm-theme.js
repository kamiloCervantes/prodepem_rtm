/**
 * @file
 * Sidebar, password toggle, and user popover interactions for RTM Theme.
 */

(function () {
  'use strict';

  if (typeof Drupal !== 'undefined' && typeof once !== 'undefined') {
    Drupal.behaviors.rtmThemeSidebar = {
      attach: function (context) {
        once('rtm-sidebar-toggle', '.rtm-sidebar-toggle', context).forEach(function (btn) {
          btn.addEventListener('click', function () {
            const nav = document.getElementById('rtm-sidebar-nav');
            if (!nav) {
              return;
            }
            const isOpen = nav.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
          });
        });

        once('rtm-password-toggle', '.rtm-auth-card input[type="password"]', context).forEach(function (input) {
          const eyeOpenSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
          const eyeOffSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

          const wrap = document.createElement('div');
          wrap.className = 'rtm-password-wrap';
          input.parentNode.insertBefore(wrap, input);
          wrap.appendChild(input);

          const toggle = document.createElement('button');
          toggle.type = 'button';
          toggle.className = 'rtm-password-toggle';
          toggle.setAttribute('aria-pressed', 'false');
          toggle.setAttribute('aria-label', Drupal.t('Mostrar contraseña'));
          toggle.setAttribute('title', Drupal.t('Mostrar contraseña'));
          toggle.innerHTML = eyeOpenSvg;
          toggle.addEventListener('click', function () {
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            const label = showing ? Drupal.t('Mostrar contraseña') : Drupal.t('Ocultar contraseña');
            toggle.setAttribute('aria-pressed', showing ? 'false' : 'true');
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label);
            toggle.innerHTML = showing ? eyeOpenSvg : eyeOffSvg;
          });
          wrap.appendChild(toggle);
        });
      }
    };
  }

  document.addEventListener('click', function (e) {
    const popover = document.getElementById('rtm-user-popover');
    const trigger = document.querySelector('.rtm-user-trigger');
    if (!popover || !trigger) {
      return;
    }
    if (popover.classList.contains('is-open') && !popover.contains(e.target) && !trigger.contains(e.target)) {
      popover.classList.remove('is-open');
      trigger.setAttribute('aria-expanded', 'false');
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') {
      return;
    }
    const popover = document.getElementById('rtm-user-popover');
    const trigger = document.querySelector('.rtm-user-trigger');
    if (popover && trigger && popover.classList.contains('is-open')) {
      popover.classList.remove('is-open');
      trigger.setAttribute('aria-expanded', 'false');
    }
  });

  // AJAX filtering & pagination for /solicitudes Twig listing.
  (function () {
    const pageWrap = document.querySelector('.rtm-requests-page');
    const filterForm = document.getElementById('rtm-requests-filter-form');
    const tableContainer = document.getElementById('rtm-requests-table-container');
    if (!pageWrap || !filterForm || !tableContainer) {
      return;
    }

    const ajaxUrl = pageWrap.getAttribute('data-ajax-url');
    if (!ajaxUrl) {
      return;
    }

    function loadRequests(pageIndex) {
      const params = new URLSearchParams(new FormData(filterForm));
      if (typeof pageIndex === 'number' && pageIndex > 0) {
        params.set('page', String(pageIndex));
      }
      const query = params.toString();
      const targetUrl = query ? ajaxUrl + '?' + query : ajaxUrl;

      tableContainer.style.opacity = '0.55';
      fetch(targetUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (resp) { return resp.json(); })
        .then(function (data) {
          if (data && typeof data.html === 'string') {
            tableContainer.innerHTML = data.html;
          }
          const newUrl = window.location.pathname + (query ? '?' + query : '');
          window.history.replaceState({}, '', newUrl);
          document.querySelectorAll('.rtm-export-link').forEach(function (link) {
            const base = link.getAttribute('data-base-url');
            if (base) {
              link.setAttribute('href', query ? base + '?' + query : base);
            }
          });
        })
        .finally(function () {
          tableContainer.style.opacity = '1';
        });
    }

    filterForm.addEventListener('submit', function (e) {
      e.preventDefault();
      loadRequests(0);
    });

    filterForm.querySelectorAll('select, input[type="checkbox"], input[type="date"]').forEach(function (el) {
      el.addEventListener('change', function () {
        loadRequests(0);
      });
    });

    const resetBtn = document.getElementById('rtm-requests-reset');
    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        filterForm.reset();
        filterForm.querySelectorAll('input[type="text"], input[type="date"]').forEach(function (inp) {
          inp.value = '';
        });
        loadRequests(0);
      });
    }

    tableContainer.addEventListener('click', function (e) {
      const link = e.target.closest('.rtm-page-link');
      if (!link) {
        return;
      }
      e.preventDefault();
      const parent = link.closest('.page-item');
      if (parent && parent.classList.contains('disabled')) {
        return;
      }
      const page = parseInt(link.getAttribute('data-page') || '0', 10);
      loadRequests(isNaN(page) ? 0 : page);
    });
  })();
})();
