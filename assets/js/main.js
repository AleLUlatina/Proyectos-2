(() => {
  'use strict';

  const menuToggle = document.querySelector('.menu-toggle');
  const primaryNav = document.querySelector('.primary-nav');

  if (menuToggle && primaryNav) {
    const closeMenu = () => {
      menuToggle.setAttribute('aria-expanded', 'false');
      menuToggle.setAttribute('aria-label', 'Abrir menú');
      primaryNav.classList.remove('is-open');
      document.body.classList.remove('menu-open');
    };

    menuToggle.addEventListener('click', () => {
      const isOpen = menuToggle.getAttribute('aria-expanded') === 'true';
      menuToggle.setAttribute('aria-expanded', String(!isOpen));
      menuToggle.setAttribute('aria-label', isOpen ? 'Abrir menú' : 'Cerrar menú');
      primaryNav.classList.toggle('is-open', !isOpen);
      document.body.classList.toggle('menu-open', !isOpen);
    });

    primaryNav.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeMenu));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') closeMenu();
    });
    document.addEventListener('click', (event) => {
      if (menuToggle.getAttribute('aria-expanded') === 'true' &&
          !primaryNav.contains(event.target) && !menuToggle.contains(event.target)) closeMenu();
    });
  }

  const slides = Array.from(document.querySelectorAll('.hero-slide'));
  const dots = Array.from(document.querySelectorAll('.carousel-dot'));
  const currentSlide = document.querySelector('.current-slide');
  if (slides.length > 1 && dots.length === slides.length) {
    let activeIndex = 0;
    let timer;
    const showSlide = (index) => {
      activeIndex = index;
      slides.forEach((slide, i) => {
        slide.classList.toggle('is-active', i === index);
        slide.setAttribute('aria-hidden', String(i !== index));
      });
      dots.forEach((dot, i) => {
        dot.classList.toggle('is-active', i === index);
        dot.setAttribute('aria-pressed', String(i === index));
      });
      if (currentSlide) currentSlide.textContent = String(index + 1).padStart(2, '0');
    };
    const startTimer = () => {
      window.clearInterval(timer);
      if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        timer = window.setInterval(() => showSlide((activeIndex + 1) % slides.length), 6000);
      }
    };
    dots.forEach((dot, index) => dot.addEventListener('click', () => {
      showSlide(index);
      startTimer();
    }));
    startTimer();
  }

  const revealItems = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });
    revealItems.forEach((item) => revealObserver.observe(item));
  } else {
    revealItems.forEach((item) => item.classList.add('is-visible'));
  }

  const statNumbers = document.querySelectorAll('.stat-number[data-count]');
  const animateCounter = (element) => {
    const target = Number(element.dataset.count);
    const suffix = element.dataset.suffix || '';
    const duration = 1000;
    const start = performance.now();
    const update = (now) => {
      const progress = Math.min((now - start) / duration, 1);
      const eased = 1 - Math.pow(1 - progress, 3);
      element.textContent = `${Math.round(target * eased)}${suffix}`;
      if (progress < 1) window.requestAnimationFrame(update);
    };
    window.requestAnimationFrame(update);
  };
  if ('IntersectionObserver' in window && statNumbers.length) {
    const counterObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          animateCounter(entry.target);
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.5 });
    statNumbers.forEach((number) => counterObserver.observe(number));
  } else {
    statNumbers.forEach((number) => {
      number.textContent = `${number.dataset.count}${number.dataset.suffix || ''}`;
    });
  }

  const backToTop = document.querySelector('.back-to-top');
  if (backToTop) {
    const updateBackToTop = () => backToTop.classList.toggle('is-visible', window.scrollY > 420);
    window.addEventListener('scroll', updateBackToTop, { passive: true });
    updateBackToTop();
    backToTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }

  document.querySelectorAll('[data-year]').forEach((element) => {
    element.textContent = String(new Date().getFullYear());
  });

  const authPanels = Array.from(document.querySelectorAll('[data-auth-panel]'));
  if (authPanels.length) {
    const authTabs = Array.from(document.querySelectorAll('.auth-tab[data-auth-view]'));
    const setAuthView = (view, updateHash) => {
      const selectedPanel = authPanels.find((panel) => panel.dataset.authPanel === view);
      if (!selectedPanel) return;
      authPanels.forEach((panel) => {
        panel.hidden = panel !== selectedPanel;
      });
      authTabs.forEach((tab) => {
        const selected = tab.dataset.authView === view;
        tab.classList.toggle('is-active', selected);
        tab.setAttribute('aria-selected', String(selected));
        tab.tabIndex = selected ? 0 : -1;
      });
      if (updateHash) window.history.replaceState(null, '', `#${view}`);
    };
    const initialView = window.location.hash.slice(1);
    setAuthView(authPanels.some((panel) => panel.dataset.authPanel === initialView) ? initialView : 'acceso', false);
    document.querySelectorAll('[data-auth-view]').forEach((control) => {
      control.addEventListener('click', () => setAuthView(control.dataset.authView, true));
    });
    window.addEventListener('hashchange', () => {
      const view = window.location.hash.slice(1);
      if (authPanels.some((panel) => panel.dataset.authPanel === view)) setAuthView(view, false);
    });

    document.querySelectorAll('[data-auth-form]').forEach((form) => {
      form.addEventListener('submit', (event) => {
        const status = form.querySelector('.auth-status');
        if (form.dataset.authForm === 'crear-cuenta') {
          const password = form.elements.password;
          const confirmation = form.elements['password-confirm'];
          const error = document.querySelector('#register-password-error');
          const mismatch = password.value !== confirmation.value;
          error.textContent = mismatch ? 'Las contraseñas no coinciden.' : '';
          confirmation.setAttribute('aria-invalid', String(mismatch));
          if (mismatch) {
            event.preventDefault();
            confirmation.focus();
            status.textContent = 'Revisa la confirmación de tu contraseña.';
          }
        } else if (form.dataset.authForm === 'recuperar-contrasena') {
          event.preventDefault();
          status.textContent = 'El correo es válido, pero esta demostración no envía mensajes. Conecta un servicio de autenticación para habilitar la recuperación.';
        }
      });
    });
  }

  const filterButtons = document.querySelectorAll('.filter-chip[data-filter]');
  const catalogCards = document.querySelectorAll('.catalog-card[data-category]');
  filterButtons.forEach((button) => button.addEventListener('click', () => {
    const filter = button.dataset.filter;
    filterButtons.forEach((item) => {
      const selected = item === button;
      item.classList.toggle('is-selected', selected);
      item.setAttribute('aria-pressed', String(selected));
    });
    catalogCards.forEach((card) => {
      card.classList.toggle('is-hidden', filter !== 'all' && card.dataset.category !== filter);
    });
  }));

  const contactForm = document.querySelector('#contact-form');
  if (contactForm) {
    const fields = {
      name: {
        input: contactForm.elements.name,
        error: document.querySelector('#name-error'),
        validate: (value) => value.trim().length >= 2 ? '' : 'Escribe tu nombre (al menos 2 caracteres).'
      },
      email: {
        input: contactForm.elements.email,
        error: document.querySelector('#email-error'),
        validate: (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim()) ? '' : 'Escribe un correo electrónico válido.'
      },
      message: {
        input: contactForm.elements.message,
        error: document.querySelector('#message-error'),
        validate: (value) => value.trim().length >= 10 ? '' : 'Cuéntanos un poco más (al menos 10 caracteres).'
      }
    };
    const consent = contactForm.elements.consent;
    const consentError = document.querySelector('#consent-error');
    const status = document.querySelector('#form-status');

    Object.values(fields).forEach(({ input, error, validate }) => {
      input.addEventListener('input', () => {
        const message = validate(input.value);
        input.classList.toggle('invalid', Boolean(message));
        input.setAttribute('aria-invalid', String(Boolean(message)));
        error.textContent = message;
        if (status) status.textContent = '';
      });
    });
    consent.addEventListener('change', () => {
      consentError.textContent = consent.checked ? '' : 'Debes aceptar para continuar.';
      if (status) status.textContent = '';
    });
    contactForm.addEventListener('submit', (event) => {
      event.preventDefault();
      let firstInvalid;
      let isValid = true;
      Object.values(fields).forEach(({ input, error, validate }) => {
        const message = validate(input.value);
        input.classList.toggle('invalid', Boolean(message));
        input.setAttribute('aria-invalid', String(Boolean(message)));
        error.textContent = message;
        if (message) {
          isValid = false;
          if (!firstInvalid) firstInvalid = input;
        }
      });
      consentError.textContent = consent.checked ? '' : 'Debes aceptar para continuar.';
      if (!consent.checked) {
        isValid = false;
        if (!firstInvalid) firstInvalid = consent;
      }
      if (!isValid) {
        if (status) status.textContent = 'Revisa los campos indicados para continuar.';
        firstInvalid.focus();
        return;
      }
      if (status) status.textContent = '¡Gracias! El formulario está validado. Este sitio de demostración no envía ni almacena la información.';
    });
  }
})();
