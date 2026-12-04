/**
 * @file
 * Sidebar, password toggle, and user popover interactions for RTM Theme.
 */

(function (Drupal, once) {
  'use strict';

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
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'rtm-password-toggle';
        toggle.setAttribute('aria-pressed', 'false');
        toggle.textContent = Drupal.t('Mostrar contraseña');
        toggle.addEventListener('click', function () {
          const showing = input.type === 'text';
          input.type = showing ? 'password' : 'text';
          toggle.setAttribute('aria-pressed', showing ? 'false' : 'true');
          toggle.textContent = showing ? Drupal.t('Mostrar contraseña') : Drupal.t('Ocultar contraseña');
        });
        input.parentNode.insertBefore(toggle, input.nextSibling);
      });
    }
  };
})(Drupal, once);

// Direct event delegation for the user popover so it always works regardless of aggregation.
document.addEventListener('click', function (e) {
  const popover = document.getElementById('rtm-user-popover');
  const trigger = document.querySelector('.rtm-user-trigger');
  if (!popover || !trigger) {
    return;
  }

  if (trigger.contains(e.target)) {
    e.preventDefault();
    e.stopPropagation();
    const isOpen = popover.classList.toggle('is-open');
    trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    return;
  }

  if (popover.classList.contains('is-open') && !popover.contains(e.target)) {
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
