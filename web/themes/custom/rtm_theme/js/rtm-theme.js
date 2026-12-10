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
})();
