(function () {
    var form = document.getElementById('emmie-form');
    var sending = false;

    // One submission per page view: the button goes off and says it is sending, so a second click or tap sends nothing.
    var lock = function () {
        sending = true;
        var button = form ? form.querySelector('button[type="submit"]') : null;
        if (button) {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            if (button.getAttribute('data-sending-label')) {
                button.textContent = button.getAttribute('data-sending-label');
            }
        }
    };

    if (form) {
        form.addEventListener('submit', function (event) {
            if (sending) {
                event.preventDefault();
                return;
            }
            lock();
        });

        // A page the browser restores on Back keeps the button as it was left; it may be sent again from there.
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) {
                return;
            }
            sending = false;
            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }
        });
    }

    // The callback reCAPTCHA calls when the visitor passes; it sends the intake form. form.submit() fires no submit
    // event, so it locks the form itself.
    window.wp2emmieRecaptchaSubmit = function () {
        if (!form || sending) {
            return;
        }
        lock();
        form.submit();
    };

    // Contact person toggle
    var checkbox = document.getElementById('wp2emmie-has-contact');
    var fields = document.getElementById('wp2emmie-contact-fields');
    if (checkbox && fields) {
        var toggleContact = function () {
            fields.style.display = checkbox.checked ? 'block' : 'none';
        };
        checkbox.addEventListener('change', toggleContact);
        toggleContact();
    }

    // Referral source "Anders" toggle
    var referralSelect = document.getElementById('wp2emmie-referral-source');
    var referralOther = document.getElementById('wp2emmie-referral-other');
    if (referralSelect && referralOther) {
        var toggleReferralOther = function () {
            referralOther.style.display = referralSelect.value === 'Anders' ? 'inline' : 'none';
        };
        referralSelect.addEventListener('change', toggleReferralOther);
        toggleReferralOther();
    }
})();
