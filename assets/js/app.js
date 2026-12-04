// Wait until the HTML DOM is fully parsed before querying elements or binding listeners.
document.addEventListener('DOMContentLoaded', () => {
    // Define client-side regular expressions required across KutusConnect forms.
    const REGEX = {
        // Standard email pattern requiring local part, @ symbol, domain, and TLD.
        email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
        // Kenyan mobile format starting with 2547..., 07..., 2541..., or 01... followed by 8 digits.
        kenyanPhone: /^(?:2547|07|2541|01)\d{8}$/,
        // Minimum 8 characters of any non-newline character for passwords.
        passwordMin8: /^.{8,}$/,
        // Positive monetary price greater than zero with up to two decimal places.
        positivePrice: /^(?:0\.(?:0[1-9]|[1-9]\d?)|[1-9]\d*(?:\.\d{1,2})?)$/,
    };

    /**
     * Toggle Bootstrap validation classes and optional feedback text on a form control.
     * @param {HTMLElement|null} field - Input or select element to style.
     * @param {boolean} isValid - Validation result for the field.
     * @param {string} [message] - Optional custom error message for its .invalid-feedback sibling.
     * @returns {boolean} Returns isValid for clean boolean chaining.
     */
    function setFieldValidity(field, isValid, message = '') {
        // Guard against missing DOM elements so pages without a given field never throw errors.
        if (!field) {
            return true;
        }

        // Apply Bootstrap's green valid state or red invalid state.
        field.classList.toggle('is-valid', isValid);
        field.classList.toggle('is-invalid', !isValid);

        // Update the adjacent .invalid-feedback text when a custom message is supplied.
        if (!isValid && message !== '') {
            const feedback = field.parentElement?.querySelector('.invalid-feedback');
            if (feedback) {
                feedback.textContent = message;
            }
        }

        return isValid;
    }

    /**
     * Validate a Kenyan phone number after stripping whitespace characters.
     * @param {string} rawPhone - User-entered phone string.
     * @returns {boolean} True when matching 2547.../07... (or 2541.../01...) format.
     */
    function isValidKenyanPhone(rawPhone) {
        // Remove spaces so formatted inputs like "0712 345 678" are normalized before matching.
        const cleaned = rawPhone.replace(/\s+/g, '');
        return REGEX.kenyanPhone.test(cleaned);
    }

    /**
     * Validate a positive price string (strictly > 0, up to 2 decimal places).
     * @param {string} rawPrice - User-entered numeric price string.
     * @returns {boolean} True when the price matches the positive price regex.
     */
    function isValidPositivePrice(rawPrice) {
        // Trim whitespace so trailing spaces do not fail a valid numeric input.
        const cleaned = rawPrice.trim();
        return REGEX.positivePrice.test(cleaned);
    }

    // =========================================================================
    // 1. REGISTRATION FORM: DYNAMIC PROVIDER TOGGLE & CLIENT-SIDE VALIDATION
    // =========================================================================
    const registerForm = document.getElementById('registerForm');
    const roleSelect = document.getElementById('role');
    const providerFields = document.getElementById('providerFields');
    const businessNameInput = document.getElementById('business_name');
    const phoneInput = document.getElementById('phone');

    /**
     * Show or hide provider-specific fields based on the selected account role.
     */
    function syncProviderFields() {
        // Exit early if the current page does not contain the registration role controls.
        if (!roleSelect || !providerFields) {
            return;
        }

        // Determine whether the user selected the 'provider' role.
        const isProvider = roleSelect.value === 'provider';

        // Toggle Bootstrap's d-none utility class to show or hide the provider section.
        providerFields.classList.toggle('d-none', !isProvider);

        // Enable HTML required attributes only while provider fields are visible.
        if (businessNameInput) {
            businessNameInput.required = isProvider;
            if (!isProvider) {
                // Clear stale validation styling when switching back to visitor.
                businessNameInput.classList.remove('is-valid', 'is-invalid');
            }
        }

        if (phoneInput) {
            phoneInput.required = isProvider;
            if (!isProvider) {
                // Clear stale validation styling when switching back to visitor.
                phoneInput.classList.remove('is-valid', 'is-invalid');
            }
        }
    }

    if (roleSelect) {
        // Run immediately on load so sticky POST values (role=provider) keep fields visible.
        syncProviderFields();
        // Update visibility whenever the user switches between Visitor and Provider.
        roleSelect.addEventListener('change', syncProviderFields);
    }

    if (registerForm) {
        const fullNameInput = document.getElementById('full_name');
        const emailInput = document.getElementById('email');
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirm_password');

        /**
         * Validate all registration inputs and return true only when every check passes.
         * @returns {boolean}
         */
        function validateRegisterForm() {
            let formValid = true;

            // Validate full name has at least 2 non-whitespace characters.
            const nameOk = fullNameInput && fullNameInput.value.trim().length >= 2;
            formValid = setFieldValidity(fullNameInput, Boolean(nameOk)) && formValid;

            // Validate email format using the client-side email regex.
            const emailOk = emailInput && REGEX.email.test(emailInput.value.trim());
            formValid = setFieldValidity(emailInput, Boolean(emailOk)) && formValid;

            // Validate password length meets the minimum 8-character regex rule.
            const passwordVal = passwordInput ? passwordInput.value : '';
            const passwordOk = REGEX.passwordMin8.test(passwordVal);
            formValid = setFieldValidity(passwordInput, passwordOk) && formValid;

            // Validate confirm password matches the password and is non-empty.
            const confirmVal = confirmPasswordInput ? confirmPasswordInput.value : '';
            const confirmOk = passwordOk && confirmVal === passwordVal;
            formValid = setFieldValidity(confirmPasswordInput, confirmOk) && formValid;

            // Block any non-visitor/non-provider role tampering in the DOM.
            const roleVal = roleSelect ? roleSelect.value : '';
            const roleOk = roleVal === 'visitor' || roleVal === 'provider';
            formValid = setFieldValidity(roleSelect, roleOk) && formValid;

            // Validate provider-only fields when registering as a service provider.
            if (roleVal === 'provider') {
                const businessOk = businessNameInput && businessNameInput.value.trim().length >= 2;
                formValid = setFieldValidity(businessNameInput, Boolean(businessOk)) && formValid;

                const phoneOk = phoneInput && isValidKenyanPhone(phoneInput.value);
                formValid = setFieldValidity(
                    phoneInput,
                    Boolean(phoneOk),
                    'Enter a valid Kenyan phone number (07XXXXXXXX or 2547XXXXXXXX).'
                ) && formValid;
            }

            return formValid;
        }

        // Prevent form submission and focus the first invalid field when validation fails.
        registerForm.addEventListener('submit', (event) => {
            if (!validateRegisterForm()) {
                event.preventDefault();
                const firstInvalid = registerForm.querySelector('.is-invalid');
                firstInvalid?.focus();
            }
        });
    }

    // =========================================================================
    // 2. LOGIN FORM: CLIENT-SIDE VALIDATION & DEMO QUICK-FILL BUTTONS
    // =========================================================================
    const loginForm = document.getElementById('loginForm');

    if (loginForm) {
        const loginEmail = document.getElementById('email');
        const loginPassword = document.getElementById('password');
        const demoButtons = document.querySelectorAll('[data-demo-email]');

        // Bind click handlers to each Demo Quick-Fill button to populate seeded credentials.
        demoButtons.forEach((button) => {
            button.addEventListener('click', () => {
                // Read email and password stored on the button's data-* attributes.
                const demoEmail = button.getAttribute('data-demo-email') || '';
                const demoPassword = button.getAttribute('data-demo-password') || '';

                // Fill the email and password fields and highlight them as valid.
                if (loginEmail) {
                    loginEmail.value = demoEmail;
                    setFieldValidity(loginEmail, REGEX.email.test(demoEmail));
                }

                if (loginPassword) {
                    loginPassword.value = demoPassword;
                    setFieldValidity(loginPassword, REGEX.passwordMin8.test(demoPassword));
                }
            });
        });

        // Validate email regex and minimum 8-character password before posting login.php.
        loginForm.addEventListener('submit', (event) => {
            const emailOk = loginEmail && REGEX.email.test(loginEmail.value.trim());
            const passwordOk = loginPassword && REGEX.passwordMin8.test(loginPassword.value);

            const validEmail = setFieldValidity(loginEmail, Boolean(emailOk));
            const validPassword = setFieldValidity(loginPassword, Boolean(passwordOk));

            if (!validEmail || !validPassword) {
                event.preventDefault();
                const firstInvalid = loginForm.querySelector('.is-invalid');
                firstInvalid?.focus();
            }
        });
    }

    // =========================================================================
    // 3. SHARED POSITIVE PRICE VALIDATION HOOK (FOR LISTING / BUDGET FORMS)
    // =========================================================================
    const priceInputs = document.querySelectorAll('input[name="price"], [data-validate-price]');

    // Attach positive-price regex validation to any listing price input on loaded pages.
    priceInputs.forEach((priceField) => {
        const parentForm = priceField.closest('form');
        if (!parentForm) {
            return;
        }

        // Validate live on blur so providers get instant feedback on invalid or zero prices.
        priceField.addEventListener('blur', () => {
            setFieldValidity(
                priceField,
                isValidPositivePrice(priceField.value),
                'Enter a valid positive price greater than 0 (e.g., 1500 or 1500.00).'
            );
        });

        // Block form submission if the positive price regex check fails.
        parentForm.addEventListener('submit', (event) => {
            if (!isValidPositivePrice(priceField.value)) {
                event.preventDefault();
                setFieldValidity(
                    priceField,
                    false,
                    'Enter a valid positive price greater than 0 (e.g., 1500 or 1500.00).'
                );
                priceField.focus();
            }
        });
    });

    // =========================================================================
    // 4. LIVE CATALOG FILTER (INTEGRATES WITH index.php FILTER CONTROLS)
    // =========================================================================
    const keywordInput = document.getElementById('keyword');
    const maxBudgetInput = document.getElementById('max_budget');
    const categorySelect = document.getElementById('category');
    const verifiedCheckbox = document.getElementById('verified');
    const serviceCards = document.querySelectorAll('.service-card');

    // Activate live filtering only on the catalog page where filter controls and cards exist.
    if (keywordInput && maxBudgetInput && categorySelect && verifiedCheckbox && serviceCards.length > 0) {
        // Locate the Bootstrap row holding all rendered service card columns.
        const cardsRow = serviceCards[0].closest('.row');

        // Create a reusable empty-state banner shown when client-side filtering matches zero cards.
        const emptyNotice = document.createElement('div');
        emptyNotice.id = 'liveFilterEmpty';
        emptyNotice.className = 'col-12 text-center py-5 d-none';
        emptyNotice.innerHTML = '<h4>No matching services found</h4><p>Try adjusting your search keyword, budget, or category.</p>';
        if (cardsRow) {
            cardsRow.appendChild(emptyNotice);
        }

        /**
         * Parse numeric KES price from a rendered service card's body text.
         * @param {HTMLElement} card - The .service-card element.
         * @returns {number} Numeric price value or 0 if not found.
         */
        function extractCardPrice(card) {
            // Match patterns such as "KES 2,500.00" inside the card text.
            const match = card.textContent.match(/KES\s*([\d,]+(?:\.\d{1,2})?)/i);
            if (!match) {
                return 0;
            }
            // Strip thousand commas and convert to a floating-point number.
            return parseFloat(match[1].replace(/,/g, '')) || 0;
        }

        /**
         * Filter rendered catalog cards live without reloading index.php.
         */
        function applyLiveCatalogFilter() {
            const keyword = keywordInput.value.trim().toLowerCase();
            const budgetRaw = maxBudgetInput.value.trim();
            const hasBudget = budgetRaw !== '' && !Number.isNaN(Number(budgetRaw)) && Number(budgetRaw) >= 0;
            const maxBudget = hasBudget ? Number(budgetRaw) : Infinity;
            const selectedCategory = categorySelect.value.trim().toLowerCase();
            const verifiedOnly = verifiedCheckbox.checked;

            let visibleCount = 0;

            serviceCards.forEach((card) => {
                // Skip non-catalog cards (if any) that are not wrapped in a grid column.
                const column = card.closest('.col-md-6, .col-lg-4');
                if (!column) {
                    return;
                }

                // Read card text for keyword matching (title, description, provider, location).
                const cardText = card.textContent.toLowerCase();
                // Member 2 sets img alt attribute to $listing['category'].
                const cardImg = card.querySelector('img[alt]');
                const cardCategory = (cardImg?.getAttribute('alt') || '').trim().toLowerCase();
                // Member 2 renders <span class="badge bg-success">Verified Provider</span> for verified listings.
                const isVerified = Boolean(card.querySelector('.badge.bg-success'));
                const cardPrice = extractCardPrice(card);

                const matchesKeyword = keyword === '' || cardText.includes(keyword);
                const matchesCategory = selectedCategory === '' || cardCategory === selectedCategory;
                const matchesBudget = cardPrice <= maxBudget;
                const matchesVerified = !verifiedOnly || isVerified;

                const isVisible = matchesKeyword && matchesCategory && matchesBudget && matchesVerified;
                column.classList.toggle('d-none', !isVisible);

                if (isVisible) {
                    visibleCount += 1;
                }
            });

            // Toggle the client-side empty notice when all cards are hidden.
            emptyNotice.classList.toggle('d-none', visibleCount > 0);
        }

        // Bind live event listeners so results update immediately as the user interacts.
        keywordInput.addEventListener('input', applyLiveCatalogFilter);
        maxBudgetInput.addEventListener('input', applyLiveCatalogFilter);
        categorySelect.addEventListener('change', applyLiveCatalogFilter);
        verifiedCheckbox.addEventListener('change', applyLiveCatalogFilter);
    }
});
