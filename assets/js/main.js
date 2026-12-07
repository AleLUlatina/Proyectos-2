(() => {
  'use strict';

  const menuToggle = document.querySelector('.menu-toggle');
  const primaryNav = document.querySelector('.primary-nav');

  // Controla la apertura y el cierre del menú de navegación, incluido Escape y los clics externos.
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
  // Cambia las diapositivas del inicio y pausa el avance automático si se prefiere menos movimiento.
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
  // Muestra los elementos animados cuando entran en la zona visible de la página.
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
  // Anima los contadores estadísticos al aparecer en pantalla.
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
  // Muestra el botón para volver arriba después de desplazarse por la página.
  if (backToTop) {
    const updateBackToTop = () => backToTop.classList.toggle('is-visible', window.scrollY > 420);
    window.addEventListener('scroll', updateBackToTop, { passive: true });
    updateBackToTop();
    backToTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }

  // Actualiza automáticamente los elementos que muestran el año actual.
  document.querySelectorAll('[data-year]').forEach((element) => {
    element.textContent = String(new Date().getFullYear());
  });

  const authPanels = Array.from(document.querySelectorAll('[data-auth-panel]'));
  // Alterna las vistas de acceso, registro y recuperación, y valida la confirmación de contraseña.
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

  const managementTabs = Array.from(document.querySelectorAll('[data-management-tab]'));
  const managementPanels = Array.from(document.querySelectorAll('[data-management-panel]'));
  const managementHeading = document.querySelector('[data-management-heading]');
  // Administra pestañas de gestión, su navegación con teclado y la sección seleccionada.
  if (managementTabs.length && managementPanels.length) {
    const activateManagementTab = (name, updateHash) => {
      const selectedTab = managementTabs.find((tab) => tab.dataset.managementTab === name);
      const selectedPanel = managementPanels.find((panel) => panel.dataset.managementPanel === name);
      if (!selectedTab || !selectedPanel) return;

      managementTabs.forEach((tab) => {
        const selected = tab === selectedTab;
        tab.setAttribute('aria-selected', String(selected));
        tab.tabIndex = selected ? 0 : -1;
      });
      managementPanels.forEach((panel) => {
        panel.hidden = panel !== selectedPanel;
      });
      if (managementHeading) {
        managementHeading.textContent = selectedTab.dataset.managementTitle || selectedTab.textContent.trim();
      }
      if (updateHash) window.history.replaceState(null, '', `#${name}`);
    };

    const initialTab = window.location.hash.slice(1);
    activateManagementTab(
      managementTabs.some((tab) => tab.dataset.managementTab === initialTab)
        ? initialTab
        : managementTabs[0].dataset.managementTab,
      false
    );
    managementTabs.forEach((tab, index) => {
      tab.addEventListener('click', () => activateManagementTab(tab.dataset.managementTab, true));
      tab.addEventListener('keydown', (event) => {
        let nextIndex = index;
        if (event.key === 'ArrowRight') nextIndex = (index + 1) % managementTabs.length;
        else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + managementTabs.length) % managementTabs.length;
        else if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = managementTabs.length - 1;
        else return;

        event.preventDefault();
        const nextTab = managementTabs[nextIndex];
        activateManagementTab(nextTab.dataset.managementTab, true);
        nextTab.focus();
      });
    });
    window.addEventListener('hashchange', () => {
      const tab = window.location.hash.slice(1);
      if (managementTabs.some((item) => item.dataset.managementTab === tab)) {
        activateManagementTab(tab, false);
      }
    });
  }

  const equipmentRegisterToggle = document.querySelector('[data-equipment-register-toggle]');
  // Controla el formulario de equipos para registrar, editar y actualizar la vista previa del código.
  if (equipmentRegisterToggle) {
    const equipmentRegisterPanel = document.getElementById(equipmentRegisterToggle.getAttribute('aria-controls'));
    const closedLabel = equipmentRegisterToggle.querySelector('[data-register-closed]');
    const openLabel = equipmentRegisterToggle.querySelector('[data-register-open]');
    const equipmentForm = equipmentRegisterPanel && equipmentRegisterPanel.querySelector('[data-equipment-form]');
    const formTitle = equipmentRegisterPanel && equipmentRegisterPanel.querySelector('[data-equipment-form-title]');
    const submitButton = equipmentForm && equipmentForm.querySelector('[data-equipment-submit]');
    const cancelEditButton = equipmentForm && equipmentForm.querySelector('[data-equipment-cancel-edit]');
    const equipmentId = equipmentForm && equipmentForm.querySelector('[name="equipo_id"]');
    const retiredOption = equipmentForm && equipmentForm.querySelector('[data-equipment-retired-option]');
    const categorySelect = equipmentForm && equipmentForm.querySelector('[name="categoria"]');
    const codePreview = equipmentForm && equipmentForm.querySelector('#equipment-code-preview');

    if (equipmentRegisterPanel && closedLabel && openLabel && equipmentForm && formTitle &&
        submitButton && cancelEditButton && equipmentId && retiredOption && categorySelect && codePreview) {
      const setPanelOpen = (isOpen) => {
        equipmentRegisterPanel.hidden = !isOpen;
        equipmentRegisterToggle.setAttribute('aria-expanded', String(isOpen));
        closedLabel.hidden = isOpen;
        openLabel.hidden = !isOpen;
      };

      const setFormMode = (isEditing) => {
        formTitle.textContent = isEditing ? 'Editar equipo' : 'Registrar equipo';
        submitButton.textContent = isEditing ? 'Guardar cambios' : 'Agregar equipo';
        cancelEditButton.hidden = !isEditing;
        retiredOption.hidden = !isEditing;
        retiredOption.disabled = !isEditing;
      };

      const updateCodePreview = () => {
        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        codePreview.value = selectedOption ? selectedOption.dataset.codePreview || '' : '';
      };

      categorySelect.addEventListener('change', () => {
        if (!equipmentId.value) updateCodePreview();
      });

      equipmentRegisterToggle.addEventListener('click', () => {
        const isExpanded = equipmentRegisterToggle.getAttribute('aria-expanded') === 'true';
        if (isExpanded) {
          equipmentForm.reset();
          equipmentId.value = '';
          setFormMode(false);
          updateCodePreview();
        }
        setPanelOpen(!isExpanded);
      });

      cancelEditButton.addEventListener('click', () => {
        equipmentForm.reset();
        equipmentId.value = '';
        setFormMode(false);
        updateCodePreview();
      });

      document.querySelectorAll('[data-equipment-edit]').forEach((editButton) => {
        editButton.addEventListener('click', () => {
          equipmentForm.reset();
          equipmentId.value = editButton.dataset.equipmentId;
          codePreview.value = editButton.dataset.equipmentCode;
          equipmentForm.querySelector('[name="nombre"]').value = editButton.dataset.equipmentName;
          categorySelect.value = editButton.dataset.equipmentCategory;
          equipmentForm.querySelector('[name="descripcion"]').value = editButton.dataset.equipmentDescription;
          retiredOption.hidden = false;
          retiredOption.disabled = false;
          equipmentForm.querySelector('[name="estado"]').value = editButton.dataset.equipmentStatus;
          setFormMode(true);
          setPanelOpen(true);
          equipmentForm.querySelector('[name="nombre"]').focus();
        });
      });
    }
  }

  // Despliega el formulario para indicar el motivo de rechazo y permite cancelarlo.
  document.querySelectorAll('[data-rejection-toggle]').forEach((toggle) => {
    const form = toggle.closest('form');
    const actions = form && form.querySelector('[data-rejection-actions]');
    const rejectionPanel = form && form.querySelector('[data-rejection-panel]');
    const reason = form && form.querySelector('[name="motivo"]');
    const cancelButton = form && form.querySelector('[data-rejection-cancel]');
    if (!form || !actions || !rejectionPanel || !reason || !cancelButton) return;

    const setRejectionOpen = (isOpen) => {
      actions.hidden = isOpen;
      rejectionPanel.hidden = !isOpen;
      toggle.setAttribute('aria-expanded', String(isOpen));
      reason.disabled = !isOpen;
      if (!isOpen) reason.value = '';
    };

    toggle.addEventListener('click', () => {
      setRejectionOpen(true);
      reason.focus();
    });
    cancelButton.addEventListener('click', () => {
      setRejectionOpen(false);
      toggle.focus();
    });
  });

  const filterButtons = document.querySelectorAll('.filter-chip[data-filter]');
  const catalogCards = document.querySelectorAll('.catalog-card[data-category]');
  // Filtra las tarjetas del catálogo general según la categoría elegida.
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

  const equipmentCategoryFilters = Array.from(document.querySelectorAll('[data-equipment-filter]'));
  const equipmentCategoryCards = Array.from(document.querySelectorAll('[data-equipment-category]'));
  const equipmentFilterEmpty = document.querySelector('[data-equipment-filter-empty]');
  let selectedEquipmentFilter = 'all';
  let activeLoanRequestCard = null;

  // Aplica la categoría seleccionada y, durante una solicitud, deja visible solo el equipo activo.
  const renderEquipmentCards = () => {
    let visibleCount = 0;
    equipmentCategoryCards.forEach((card) => {
      const matchesCategory = selectedEquipmentFilter === 'all' ||
        card.dataset.equipmentCategory === selectedEquipmentFilter;
      const visible = matchesCategory && (!activeLoanRequestCard || activeLoanRequestCard === card);
      card.classList.toggle('is-hidden', !visible);
      if (visible) visibleCount += 1;
    });
    if (equipmentFilterEmpty) equipmentFilterEmpty.hidden = visibleCount > 0;
  };

  const closeLoanRequestForm = (card) => {
    const toggle = card.querySelector('[data-loan-form-toggle]');
    const form = card.querySelector('[data-loan-request-form]');
    if (!toggle || !form) return;
    toggle.setAttribute('aria-expanded', 'false');
    toggle.hidden = false;
    form.reset();
    form.hidden = true;
    if (activeLoanRequestCard === card) activeLoanRequestCard = null;
  };

  const initiallySelectedFilter = equipmentCategoryFilters.find((button) => button.getAttribute('aria-pressed') === 'true');
  if (initiallySelectedFilter) selectedEquipmentFilter = initiallySelectedFilter.dataset.equipmentFilter;

  // Cambia el filtro de equipos y cierra cualquier solicitud abierta al seleccionar otra categoría.
  equipmentCategoryFilters.forEach((button) => {
    button.addEventListener('click', () => {
      if (activeLoanRequestCard) closeLoanRequestForm(activeLoanRequestCard);
      selectedEquipmentFilter = button.dataset.equipmentFilter;
      equipmentCategoryFilters.forEach((filterButton) => {
        filterButton.setAttribute('aria-pressed', String(filterButton === button));
      });
      renderEquipmentCards();
    });
  });

  // Abre el formulario de préstamo de un equipo y permite cancelarlo sin enviar la solicitud.
  document.querySelectorAll('[data-loan-form-toggle]').forEach((toggle) => {
    const loanForm = document.getElementById(toggle.getAttribute('aria-controls'));
    const card = toggle.closest('[data-equipment-category]');
    const startDate = loanForm && loanForm.querySelector('input[name="fecha_inicio"]');
    const cancelButton = loanForm && loanForm.querySelector('[data-loan-form-cancel]');
    if (!loanForm || !card || !startDate || !cancelButton) return;

    toggle.addEventListener('click', () => {
      if (activeLoanRequestCard) closeLoanRequestForm(activeLoanRequestCard);
      activeLoanRequestCard = card;
      toggle.setAttribute('aria-expanded', 'true');
      toggle.hidden = true;
      loanForm.hidden = false;
      renderEquipmentCards();
      startDate.focus();
    });

    cancelButton.addEventListener('click', () => {
      closeLoanRequestForm(card);
      renderEquipmentCards();
      toggle.focus();
    });
  });

  renderEquipmentCards();

  const contactForm = document.querySelector('#contact-form');
  // Valida los datos y el consentimiento del formulario de contacto antes de mostrar su resultado.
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
