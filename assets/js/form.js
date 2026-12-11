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
    var referralSelect = document.getElementById('client_referral_source');
    var referralOther = document.getElementById('wp2emmie-referral-other');
    if (referralSelect && referralOther) {
        var toggleReferralOther = function () {
            referralOther.style.display = referralSelect.value === 'Anders' ? 'inline' : 'none';
        };
        referralSelect.addEventListener('change', toggleReferralOther);
        toggleReferralOther();
    }

    // Address, as a good web shop does it: the visitor types postal code and house number, and street and city fill in
    // from PDOK's Locatieserver (free, no key). When the lookup fails, is slow or finds nothing, the visitor types them.
    var zipcode = document.getElementById('client_zipcode');
    var number = document.getElementById('client_number');
    var addition = document.getElementById('client_number_addition');
    var street = document.getElementById('client_street');
    var city = document.getElementById('client_city');
    var address = document.getElementById('wp2emmie-address');
    var addressError = document.getElementById('wp2emmie-address-error');
    var addressStatus = document.getElementById('wp2emmie-address-status');
    if (zipcode && number && addition && street && city && address && addressError && addressStatus) {
        var zipcodePattern = /^\s*([1-9][0-9]{3})\s*([a-zA-Z]{2})\s*$/;
        var numberWithAddition = /^\s*([1-9][0-9]*)\s*-?\s*(\S.*)$/;
        var lookupUrl = 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free';
        var lastLookup = '';
        var lookupTimer = null;
        var lookupRequest = null;

        var formatZipcode = function (value) {
            var parts = zipcodePattern.exec(value);
            return parts ? parts[1] + ' ' + parts[2].toUpperCase() : null;
        };

        var showZipcodeError = function (show) {
            var message = show ? zipcode.getAttribute('data-invalid-message') || '' : '';
            zipcode.setCustomValidity(message);
            zipcode.classList.toggle('wp2emmie-field-error', show);
            if (show) {
                zipcode.setAttribute('aria-invalid', 'true');
            } else {
                zipcode.removeAttribute('aria-invalid');
            }
            addressError.textContent = message;
        };

        var showStatus = function (message) {
            addressStatus.textContent = message;
        };

        // Fills a field the visitor left empty or that an earlier lookup filled; what the visitor typed stays.
        var fill = function (field, value) {
            if (value && (field.value === '' || field.value === field.getAttribute('data-filled'))) {
                field.value = value;
                field.setAttribute('data-filled', value);
            }
        };

        var lookup = function () {
            var formatted = formatZipcode(zipcode.value);
            if (!formatted || !/^[1-9][0-9]*$/.test(number.value.trim())) {
                return;
            }
            var key = formatted.replace(' ', '') + ' ' + number.value.trim();
            if (key === lastLookup || !window.fetch) {
                return;
            }
            lastLookup = key;
            if (lookupRequest) {
                lookupRequest.abort();
            }
            var request = window.AbortController ? new AbortController() : null;
            lookupRequest = request;
            var timeout = window.setTimeout(function () {
                if (request) {
                    request.abort();
                }
            }, 4000);
            var query = 'postcode:' + key.split(' ')[0] + ' and huisnummer:' + key.split(' ')[1];
            address.setAttribute('aria-busy', 'true');
            showStatus('');

            window.fetch(lookupUrl + '?fq=type:adres&rows=1&fl=straatnaam,woonplaatsnaam&q=' + encodeURIComponent(query), {
                signal: request ? request.signal : undefined,
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    return response.json();
                })
                .then(function (data) {
                    var found = data && data.response && data.response.docs && data.response.docs[0];
                    if (!found) {
                        showStatus(addressStatus.getAttribute('data-not-found') || '');
                        return;
                    }
                    fill(street, found.straatnaam);
                    fill(city, found.woonplaatsnaam);
                })
                .catch(function () {
                    // Slow, blocked or offline: nothing to say, the visitor fills in street and city.
                    lastLookup = '';
                })
                .then(function () {
                    window.clearTimeout(timeout);
                    if (lookupRequest === request) {
                        address.removeAttribute('aria-busy');
                    }
                });
        };

        var lookupSoon = function () {
            window.clearTimeout(lookupTimer);
            lookupTimer = window.setTimeout(lookup, 350);
        };

        zipcode.addEventListener('input', function () {
            if (formatZipcode(zipcode.value)) {
                showZipcodeError(false);
                lookupSoon();
            }
        });
        zipcode.addEventListener('blur', function () {
            var formatted = formatZipcode(zipcode.value);
            if (formatted) {
                zipcode.value = formatted;
            }
            showZipcodeError(zipcode.value.trim() !== '' && !formatted);
        });

        // "31a" or "31-2" in the house number moves the part after the number to the addition.
        var splitNumber = function () {
            var parts = numberWithAddition.exec(number.value);
            if (parts && addition.value === '') {
                number.value = parts[1];
                addition.value = parts[2];
            }
        };
        number.addEventListener('input', lookupSoon);
        number.addEventListener('blur', function () {
            splitNumber();
            lookup();
        });

        // A browser that fills in a saved address puts "Europaweg 31" in the street; the number belongs in its own field.
        street.addEventListener('change', function () {
            var parts = /^(.*\D)\s+([1-9][0-9]*)\s*-?\s*([a-zA-Z0-9]{0,4})$/.exec(street.value);
            if (parts && number.value === '') {
                street.value = parts[1];
                number.value = parts[2];
                if (addition.value === '') {
                    addition.value = parts[3];
                }
            }
        });

        // A postal code the visitor already filled (a form refilled after an error) is looked up too.
        if (street.value === '' || city.value === '') {
            lookup();
        }
    }
})();
