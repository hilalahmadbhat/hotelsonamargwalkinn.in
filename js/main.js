/**
 * Sonamarg Walk Inn - Main JavaScript
 */

(function () {
  'use strict';

  const ENQUIRY_ENDPOINT = 'https://send.crescentitsolutions.in/pearl/sonamargwalkinn.php';
  const DEFAULT_SUBMIT_HTML = '<i class="bi bi-send-fill me-2"></i> Send Enquiry';

  function setEnquiryAlert(type, message) {
    const alertEl = document.getElementById('enquiryFormAlert');
    if (!alertEl) return;
    alertEl.className = 'alert mb-4 alert-' + type;
    alertEl.textContent = message;
    alertEl.classList.remove('d-none');
  }

  function resetSubmitButton() {
    const submitBtn = document.getElementById('enquirySubmitBtn');
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerHTML = DEFAULT_SUBMIT_HTML;
    }
  }

  function resetRecaptchaWidget() {
    if (window.grecaptcha && typeof window.grecaptcha.reset === 'function') {
      try {
        window.grecaptcha.reset();
      } catch (e) {
        // Widget may not be rendered yet
      }
    }
  }

  async function submitEnquiryAjax(form, recaptchaToken) {
    const submitBtn = document.getElementById('enquirySubmitBtn');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending Enquiry...';
    }

    const body = new URLSearchParams();
    body.set('name', (form.elements.name && form.elements.name.value || '').trim());
    body.set('email', (form.elements.email && form.elements.email.value || '').trim());
    body.set('phone', (form.elements.phone && form.elements.phone.value || '').trim());
    body.set('message', (form.elements.message && form.elements.message.value || '').trim());
    if (recaptchaToken) {
      body.set('g-recaptcha-response', recaptchaToken);
    }

    const endpoint = form.getAttribute('action') || ENQUIRY_ENDPOINT;

    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: {
          'Accept': 'application/json, text/plain, */*',
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: body.toString()
      });

      const rawText = await response.text();
      let parsed = null;
      try {
        parsed = rawText ? JSON.parse(rawText) : null;
      } catch (e) {
        parsed = null;
      }

      const explicitError = parsed && (
        parsed.success === false ||
        parsed.ok === false ||
        parsed.status === 'error' ||
        parsed.status === false
      );

      if (!response.ok || explicitError) {
        const errMsg = (parsed && (parsed.message || parsed.error)) || 'Unable to send your enquiry right now. Please try again or call +91 8494006425.';
        setEnquiryAlert('danger', errMsg);
        return;
      }

      const successMsg = (parsed && parsed.message) || 'Thank you! Your enquiry has been sent successfully. Our front desk will contact you shortly.';
      setEnquiryAlert('success', successMsg);
      form.reset();
    } catch (err) {
      setEnquiryAlert('danger', 'Network error while sending your enquiry. Please check your connection or contact us directly at +91 8494006425.');
    } finally {
      resetSubmitButton();
      resetRecaptchaWidget();
    }
  }

  // Google Invisible reCAPTCHA callbacks (must be global for reCAPTCHA data-callback)
  window.onEnquiryRecaptchaSuccess = function (token) {
    const form = document.getElementById('enquiryForm');
    if (!form) return;
    submitEnquiryAjax(form, token);
  };

  window.onEnquiryRecaptchaError = function () {
    resetSubmitButton();
    setEnquiryAlert('warning', 'Google reCAPTCHA verification failed to connect. Please check your internet connection and try again.');
  };

  window.onEnquiryRecaptchaExpired = function () {
    resetSubmitButton();
    resetRecaptchaWidget();
  };

  document.addEventListener('DOMContentLoaded', function () {
    // 1. Navbar scroll effect
    const navbar = document.querySelector('.navbar-custom');
    if (navbar) {
      window.addEventListener('scroll', function () {
        if (window.scrollY > 40) {
          navbar.classList.add('scrolled');
        } else {
          navbar.classList.remove('scrolled');
        }
      });
    }

    // 2. Single Enquiry Form (AJAX + Google Invisible reCAPTCHA)
    const enquiryForm = document.getElementById('enquiryForm');
    if (enquiryForm) {
      enquiryForm.addEventListener('submit', function (event) {
        event.preventDefault();

        const alertEl = document.getElementById('enquiryFormAlert');
        if (alertEl) alertEl.classList.add('d-none');

        if (!enquiryForm.checkValidity()) {
          enquiryForm.reportValidity();
          return;
        }

        const submitBtn = document.getElementById('enquirySubmitBtn');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Verifying...';
        }

        if (window.grecaptcha && typeof window.grecaptcha.execute === 'function') {
          try {
            window.grecaptcha.execute();
          } catch (e) {
            window.onEnquiryRecaptchaError();
          }
        } else {
          resetSubmitButton();
          setEnquiryAlert('warning', 'Security verification is still loading or blocked. Please wait a moment and try again.');
        }
      });
    }

    // 3. Restaurant Menu Category Filtering
    const menuButtons = document.querySelectorAll('.menu-category-btn');
    const menuCategories = document.querySelectorAll('.menu-category-section');

    if (menuButtons.length > 0) {
      menuButtons.forEach(button => {
        button.addEventListener('click', function () {
          menuButtons.forEach(btn => btn.classList.remove('active'));
          this.classList.add('active');

          const targetCategory = this.getAttribute('data-category');
          menuCategories.forEach(section => {
            if (targetCategory === 'all' || section.getAttribute('data-category') === targetCategory) {
              section.style.display = 'block';
            } else {
              section.style.display = 'none';
            }
          });
        });
      });
    }
  });
})();
