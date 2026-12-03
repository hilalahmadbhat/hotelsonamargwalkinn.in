/**
 * Sonamarg Walk Inn - Main JavaScript
 */

document.addEventListener('DOMContentLoaded', function () {
  'use strict';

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

  // 2. Set default check-in & check-out dates
  const today = new Date();
  const tomorrow = new Date(today);
  tomorrow.setDate(tomorrow.getDate() + 1);

  const formatDate = (date) => {
    const d = new Date(date);
    let month = '' + (d.getMonth() + 1);
    let day = '' + d.getDate();
    const year = d.getFullYear();

    if (month.length < 2) month = '0' + month;
    if (day.length < 2) day = '0' + day;

    return [year, month, day].join('-');
  };

  const checkinInputs = document.querySelectorAll('input[type="date"].checkin-date');
  const checkoutInputs = document.querySelectorAll('input[type="date"].checkout-date');

  checkinInputs.forEach(input => {
    input.min = formatDate(today);
    if (!input.value) input.value = formatDate(today);
  });

  checkoutInputs.forEach(input => {
    input.min = formatDate(tomorrow);
    if (!input.value) input.value = formatDate(tomorrow);
  });

  // Keep checkout date after checkin date
  checkinInputs.forEach(input => {
    input.addEventListener('change', function () {
      const selected = new Date(this.value);
      const nextDay = new Date(selected);
      nextDay.setDate(nextDay.getDate() + 1);

      checkoutInputs.forEach(outInput => {
        outInput.min = formatDate(nextDay);
        if (new Date(outInput.value) <= selected) {
          outInput.value = formatDate(nextDay);
        }
      });
    });
  });

  // 3. Quick Booking Modal Trigger & Room Selection
  const bookingModal = document.getElementById('bookingModal');
  if (bookingModal) {
    bookingModal.addEventListener('show.bs.modal', function (event) {
      const button = event.relatedTarget;
      if (button && button.getAttribute('data-room-name')) {
        const roomName = button.getAttribute('data-room-name');
        const roomSelect = bookingModal.querySelector('#modalRoomSelect');
        if (roomSelect) {
          for (let i = 0; i < roomSelect.options.length; i++) {
            if (roomSelect.options[i].text.toLowerCase().includes(roomName.toLowerCase()) || 
                roomSelect.options[i].value.toLowerCase().includes(roomName.toLowerCase())) {
              roomSelect.selectedIndex = i;
              break;
            }
          }
        }
      }
    });
  }

  // Google reCAPTCHA Invisible Site Key Configuration
  window.HOTEL_RECAPTCHA_SITE_KEY = window.HOTEL_RECAPTCHA_SITE_KEY || '6Ld_TestKeySonamargWalkInnSiteKeyAAAA';

  // Automatically load Google reCAPTCHA v3 / invisible script if not yet loaded
  (function initRecaptcha() {
    if (window.HOTEL_RECAPTCHA_SITE_KEY && !document.getElementById('google-recaptcha-script')) {
      const script = document.createElement('script');
      script.id = 'google-recaptcha-script';
      script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(window.HOTEL_RECAPTCHA_SITE_KEY);
      script.async = true;
      script.defer = true;
      document.head.appendChild(script);
    }
  })();

  // Helper: Request Invisible Google reCAPTCHA token
  async function getRecaptchaToken(action = 'submit_enquiry') {
    if (!window.grecaptcha || !window.HOTEL_RECAPTCHA_SITE_KEY) {
      return '';
    }
    return new Promise((resolve) => {
      try {
        window.grecaptcha.ready(function () {
          window.grecaptcha.execute(window.HOTEL_RECAPTCHA_SITE_KEY, { action: action })
            .then(token => resolve(token || ''))
            .catch(() => resolve(''));
        });
      } catch (e) {
        resolve('');
      }
    });
  }

  // Helper: Show Feedback Confirmation Modal
  function showSuccessModal(title, message, whatsappUrl, refId, guestName) {
    let modalEl = document.getElementById('enquirySuccessModal');
    if (!modalEl) {
      const modalHtml = `
        <div class="modal fade" id="enquirySuccessModal" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-content-lux text-center border-0 shadow-lg">
              <div class="modal-body p-4 p-md-5">
                <div class="mb-3 d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 72px; height: 72px; background-color: #EBF5EF; color: #0B4D26;">
                  <i class="bi bi-check-circle-fill fs-1"></i>
                </div>
                <h3 class="modal-title font-serif text-dark fs-4 mb-2" id="successModalTitle">Enquiry Received!</h3>
                <p class="text-muted small mb-3" id="successModalMsg">Thank you! Your enquiry has been received and saved.</p>
                
                <div class="p-3 bg-light rounded-3 border mb-4 text-start small">
                  <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Enquiry Reference:</span>
                    <strong class="text-dark" id="successModalRef">#SWI-1001</strong>
                  </div>
                  <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Status:</span>
                    <span class="badge bg-success-subtle text-success">Saved to Database & Alert Sent</span>
                  </div>
                  <div class="d-flex justify-content-between">
                    <span class="text-muted">Direct Privilege:</span>
                    <strong class="text-success">Guaranteed 10% Saving Applied</strong>
                  </div>
                </div>

                <div class="d-grid gap-2">
                  <a href="#" id="successModalWhatsAppBtn" target="_blank" rel="noopener" class="btn btn-brand-green py-3">
                    <i class="bi bi-whatsapp me-2 fs-5"></i> Connect on WhatsApp for Instant Confirmation
                  </a>
                  <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close Window</button>
                </div>
              </div>
            </div>
          </div>
        </div>`;
      document.body.insertAdjacentHTML('beforeend', modalHtml);
      modalEl = document.getElementById('enquirySuccessModal');
    }

    document.getElementById('successModalTitle').textContent = title || 'Enquiry Received!';
    document.getElementById('successModalMsg').textContent = message || `Thank you ${guestName}! Our front desk has logged your request.`;
    document.getElementById('successModalRef').textContent = refId ? `#SWI-${refId}` : '#SWI-DIRECT';
    const waBtn = document.getElementById('successModalWhatsAppBtn');
    if (waBtn && whatsappUrl) {
      waBtn.href = whatsappUrl;
    }

    // Close any open booking modal first
    const openModals = document.querySelectorAll('.modal.show');
    openModals.forEach(m => {
      const bsModal = bootstrap.Modal.getInstance(m);
      if (bsModal) bsModal.hide();
    });

    const successModal = new bootstrap.Modal(modalEl);
    successModal.show();
  }

  // 4. Enhanced Booking Handler: Google reCAPTCHA + SQLite + SMTP + WhatsApp
  window.sendWhatsAppBooking = async function (formId) {
    const form = document.getElementById(formId);
    if (!form) return;

    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    const originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing Securely...';
    }

    // Collect Data
    const formData = new FormData(form);
    const payload = {};
    formData.forEach((val, key) => { payload[key] = val; });
    payload.form_type = formId;
    payload.source_page = window.location.pathname;

    // Execute Google reCAPTCHA Invisible
    payload.recaptcha_token = await getRecaptchaToken('booking_submit');

    try {
      const response = await fetch('backend/submit.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      });

      const result = await response.json();

      if (result.success) {
        showSuccessModal(
          'Reservation Request Received!',
          result.message,
          result.whatsapp_url,
          result.enquiry_id,
          payload.guest_name
        );
        form.reset();
      } else {
        alert(result.message || 'There was an issue processing your request. Please message our desk on WhatsApp.');
        if (result.whatsapp_url) {
          window.open(result.whatsapp_url, '_blank');
        }
      }
    } catch (err) {
      console.warn('API submission note (offline/static fallback):', err);
      // Fallback: build and open WhatsApp directly if backend is offline
      const name = payload.guest_name || 'Guest';
      const phone = payload.guest_phone || '';
      const checkin = payload.checkin_date || 'N/A';
      const checkout = payload.checkout_date || 'N/A';
      const guests = payload.guests_count || '2 Guests';
      const room = payload.room_type || 'Luxury Suite';
      const notes = payload.special_requests || 'None';

      const text = `*New Booking Inquiry - Sonamarg Walk Inn*\n\n` +
        `*Guest Name:* ${name}\n` +
        `*Phone:* ${phone}\n` +
        `*Room:* ${room}\n` +
        `*Check-in:* ${checkin}\n` +
        `*Check-out:* ${checkout}\n` +
        `*Guests:* ${guests}\n` +
        `*Notes:* ${notes}\n\n` +
        `Kindly confirm availability & best rates. Thank you!`;
      const fallbackUrl = `https://wa.me/917051479493?text=${encodeURIComponent(text)}`;
      window.open(fallbackUrl, '_blank');
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
      }
    }
  };

  // 5. Enhanced Contact & Table Reservation Form Handler
  window.sendContactMessage = async function (formId) {
    const form = document.getElementById(formId);
    if (!form) return;

    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    const originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending Securely...';
    }

    // Collect Data
    const formData = new FormData(form);
    const payload = {};
    formData.forEach((val, key) => { payload[key] = val; });
    payload.form_type = formId;
    payload.source_page = window.location.pathname;
    payload.guest_name = payload.name || payload.guest_name || 'Guest';
    payload.guest_phone = payload.phone || payload.guest_phone || '';
    payload.guest_email = payload.email || payload.guest_email || '';
    payload.room_type = payload.subject || payload.room_type || 'Contact Inquiry';
    payload.special_requests = payload.message || payload.special_requests || '';

    // Execute Google reCAPTCHA Invisible
    payload.recaptcha_token = await getRecaptchaToken('contact_submit');

    try {
      const response = await fetch('backend/submit.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      });

      const result = await response.json();

      if (result.success) {
        showSuccessModal(
          'Message Dispatched Successfully!',
          result.message,
          result.whatsapp_url,
          result.enquiry_id,
          payload.guest_name
        );
        form.reset();
        const alertBox = document.getElementById('contactSuccessAlert');
        if (alertBox) alertBox.classList.remove('d-none');
      } else {
        alert(result.message || 'There was an issue sending your message. Please message us directly on WhatsApp.');
        if (result.whatsapp_url) {
          window.open(result.whatsapp_url, '_blank');
        }
      }
    } catch (err) {
      console.warn('API submission note (offline/static fallback):', err);
      const name = payload.name || payload.guest_name || '';
      const phone = payload.phone || payload.guest_phone || '';
      const email = payload.email || '';
      const subject = payload.subject || 'General Inquiry';
      const msg = payload.message || '';

      const text = `*New Contact Message - Sonamarg Walk Inn*\n\n` +
        `*Name:* ${name}\n` +
        `*Phone:* ${phone}\n` +
        `*Email:* ${email}\n` +
        `*Subject:* ${subject}\n` +
        `*Message:* ${msg}\n`;
      const fallbackUrl = `https://wa.me/917051479493?text=${encodeURIComponent(text)}`;
      window.open(fallbackUrl, '_blank');

      const alertBox = document.getElementById('contactSuccessAlert');
      if (alertBox) {
        alertBox.classList.remove('d-none');
        form.reset();
      }
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
      }
    }
  };

  // 6. Restaurant Menu Category Filtering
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
