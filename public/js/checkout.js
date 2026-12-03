// Checkout page.
// Depends on app.js (formatPrice) and cart.js (getCartItems, calculateCartTotal).
//
// The cart lives in localStorage, so this script only sends WHAT was picked
// (product slug, quantity, option ids). The server looks up every price itself.
//
// The cart is NOT emptied here. It is emptied on the confirmation page, so a
// customer who cancels on Stripe's payment page still has their cart.

document.addEventListener('DOMContentLoaded', () => {
    const layout = document.getElementById('checkout-layout');
    const emptyMsg = document.getElementById('checkout-empty');
    const form = document.getElementById('checkout-form');
    const submitBtn = document.getElementById('place-order-btn');
    const formError = document.getElementById('form-error');

    const items = getCartItems();

    // Nothing in the cart: show the empty message instead of the form
    if (items.length === 0) {
        layout.hidden = true;
        emptyMsg.hidden = false;
        return;
    }

    const idleLabel = form.dataset.submitLabel || 'Place Order';

    renderSummary(items);

    let submitting = false;

    // If the customer comes back with the browser's Back button from Stripe,
    // the page can be restored with the button still disabled. Reset it.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) setBusy(false);
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (submitting) return; // ignore double clicks

        clearErrors();

        const cart = getCartItems();
        if (cart.length === 0) {
            showFormError('Your cart is empty.');
            return;
        }

        const payload = {
            name: value('name'),
            email: value('email'),
            address: value('address'),
            city: value('city'),
            state: value('state'),
            zip: value('zip'),
            items: cart.map((line) => ({
                productId: line.productId,
                qty: line.qty,
                optionIds: (line.selectedOptions || []).map((o) => o.id),
            })),
        };

        setBusy(true);

        try {
            const response = await fetch(form.dataset.placeUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': form.dataset.csrf,
                },
                body: JSON.stringify(payload),
            });

            // If the session expired, Symfony redirects to the login page (HTML, not JSON)
            const isJson = (response.headers.get('content-type') || '').includes('application/json');
            if (response.redirected || !isJson) {
                window.location.href = response.redirected ? response.url : '/login';
                return;
            }

            const data = await response.json();

            if (response.ok) {
                // Go to Stripe's payment page, or (demo mode) the confirmation page.
                // The button stays disabled while the browser navigates.
                window.location.href = data.redirect;
                return;
            }

            showServerError(data, cart);
            setBusy(false);
        } catch (err) {
            showFormError('We couldn\'t reach the server. Check your connection and try again.');
            setBusy(false);
        }
    });

    // ---- helpers -------------------------------------------------------

    function value(fieldName) {
        return form.elements[fieldName].value.trim();
    }

    function setBusy(isBusy) {
        submitting = isBusy;
        submitBtn.disabled = isBusy;
        submitBtn.textContent = isBusy ? 'Please wait…' : idleLabel;
    }

    function renderSummary(lines) {
        const list = document.getElementById('summary-lines');

        // Built with DOM methods (textContent), so item names can never inject HTML
        const rows = lines.map((line) => {
            const li = document.createElement('li');
            li.className = 'summary-line';

            const label = document.createElement('span');
            label.textContent = `${line.qty} × ${line.name}`;
            if (line.selectedOptions && line.selectedOptions.length) {
                const small = document.createElement('small');
                small.textContent = line.selectedOptions.map((o) => o.name).join(', ');
                label.appendChild(small);
            }

            const price = document.createElement('span');
            price.textContent = formatPrice(line.unitPrice * line.qty);

            li.append(label, price);
            return li;
        });

        list.replaceChildren(...rows);
        document.getElementById('summary-total').textContent = formatPrice(calculateCartTotal(lines));
    }

    function clearErrors() {
        formError.hidden = true;
        formError.textContent = '';
        form.querySelectorAll('.field-error').forEach((el) => {
            el.hidden = true;
            el.textContent = '';
        });
        Array.from(form.elements).forEach((el) => el.removeAttribute && el.removeAttribute('aria-invalid'));
    }

    function showFormError(message) {
        formError.textContent = message;
        formError.hidden = false;
        formError.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function showServerError(data, cart) {
        // Field-level problems (name, email, zip, ...)
        if (data.fields) {
            let firstInvalid = null;
            Object.entries(data.fields).forEach(([name, message]) => {
                const errorEl = form.querySelector(`[data-error-for="${name}"]`);
                const input = form.elements[name];
                if (errorEl) {
                    errorEl.textContent = message;
                    errorEl.hidden = false;
                }
                if (input) {
                    input.setAttribute('aria-invalid', 'true');
                    firstInvalid = firstInvalid || input;
                }
            });
            if (firstInvalid) firstInvalid.focus();
        }

        // Items that aren't in the product table (e.g. some home-page featured items)
        if (Array.isArray(data.unavailable) && data.unavailable.length) {
            const names = cart
                .filter((line) => data.unavailable.includes(line.productId))
                .map((line) => line.name);
            if (names.length) {
                showFormError(
                    `Sorry, ${names.join(', ')} can't be ordered online yet. ` +
                    'Please remove it from your cart and try again.'
                );
                return;
            }
        }

        showFormError(data.error || 'Something went wrong placing your order. Please try again.');
    }
});