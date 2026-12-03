document.addEventListener('DOMContentLoaded', () => {
  initContactForm();
  initCookieBuilder();
});


function initContactForm() {
  const contactForm = document.getElementById('contact-form');
  if (!contactForm) return;

  contactForm.addEventListener('submit', (e) => {
    e.preventDefault();
    console.log('Contact form submitted (stub)');
  });
}

function initCookieBuilder() {
  const baseImages = Array.from(document.querySelectorAll('.base-layer'));
  const baseSelect = document.getElementById('baseSelect');
  const frostingSelect = document.getElementById('frostingSelect');
  const toppingSelect = document.getElementById('toppingSelect');
  const prevBtn = document.getElementById('prevCookie');
  const nextBtn = document.getElementById('nextCookie');

  if (!baseSelect || baseImages.length === 0) return;

  let currentBaseIndex = 0;

  function updateBase(index) {
    baseImages.forEach((img, i) => {
      img.classList.toggle('active', i === index);
    });
    baseSelect.value = index;
    currentBaseIndex = index;
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', () => {
      let nextIndex = (currentBaseIndex - 1 + baseImages.length) % baseImages.length;
      updateBase(nextIndex);
    });
  }

  if (nextBtn) {
    nextBtn.addEventListener('click', () => {
      let nextIndex = (currentBaseIndex + 1) % baseImages.length;
      updateBase(nextIndex);
    });
  }

  baseSelect.addEventListener('change', (e) => {
    updateBase(parseInt(e.target.value, 10));
  });

  if (frostingSelect) {
    frostingSelect.addEventListener('change', (e) => {
      const frostingLayer = document.getElementById('layer-frosting');
      if (!frostingLayer) return;

      if (e.target.value === 'layer-frosting') {
        frostingLayer.classList.add('active');
      } else {
        frostingLayer.classList.remove('active');
      }
    });
  }

  if (toppingSelect) {
    toppingSelect.addEventListener('change', (e) => {
      // Hide all toppings first
      document.querySelectorAll('.overlay-layer:not(#layer-frosting)').forEach(t => {
        t.classList.remove('active');
      });
      
      // Show selected topping
      if (e.target.value !== 'none') {
        const selectedTopping = document.getElementById(e.target.value);
        if (selectedTopping) {
          selectedTopping.classList.add('active');
        }
      }
    });
  }
}



function getCatalogItems() {
  return window.CATALOG_DATA;
}


function formatPrice(amount) {
  return `$${amount.toFixed(2)}`;
}


function updateCartCountBadge() {
  const badge = document.getElementById('cart-count');
  if (!badge) return; 

  const items = typeof getCartItems === 'function' ? getCartItems() : [];
  const totalQty = items.reduce((sum, item) => sum + item.qty, 0);
  badge.textContent = totalQty;
}

document.addEventListener('DOMContentLoaded', () => {
  updateCartCountBadge();
  initTheme();
});

function initTheme() {
  const themeToggle = document.getElementById('themeToggle');

  const savedTheme = localStorage.getItem('theme');

  if (savedTheme) {
    document.documentElement.dataset.theme = savedTheme;
  }

  updateThemeButton(themeToggle);

  if (!themeToggle) return;

  themeToggle.addEventListener('click', () => {
    const currentTheme = document.documentElement.dataset.theme;

    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

    document.documentElement.dataset.theme = newTheme;

    
    localStorage.setItem('theme', newTheme);

    updateThemeButton(themeToggle);
  });
}

function updateThemeButton(themeToggle) {
  if (!themeToggle) return;

  if (document.documentElement.dataset.theme === 'dark') {
    themeToggle.textContent = 'Light Mode';
  } else {
    themeToggle.textContent = 'Dark Mode';
  }
}

// ---- Unfinished "bundle upsell" feature below (not wired to any real
// button — no element in inventory.html has class "add-to-cart-btn",
// so addToCartBtn was null and calling .addEventListener on it crashed
// the page). Guarded with a null check so it no longer breaks the rest
// of the site; left in place rather than deleted since it looks like
// someone's in-progress work. Worth a team conversation before relying
// on it further — addToCart(pendingItem) here passes a {name, price}
// object, which doesn't match cart.js's actual addToCart(productId,
// selectedOptions) signature, so this wouldn't function correctly even
// once wired to a real button.
const addToCartBtn = document.querySelector('.add-to-cart-btn');
const bundleModal = document.getElementById('bundleModal');
const addBundleBtn = document.getElementById('addBundleBtn');
const skipBundleBtn = document.getElementById('skipBundleBtn');

let pendingItem = null;

if (addToCartBtn) {
  addToCartBtn.addEventListener('click', (e) => {
    e.preventDefault();

    pendingItem = {
      name: addToCartBtn.dataset.name,
      price: parseFloat(addToCartBtn.dataset.price)
    };

    bundleModal.classList.add('active');
  });
}

if (addBundleBtn) {
  addBundleBtn.addEventListener('click', () => {
    const bundleItem = { name: "Accessory Bundle", price: 15.00 };

    addToCart(pendingItem);
    addToCart(bundleItem);

    closeModal();
  });
}

if (skipBundleBtn) {
  skipBundleBtn.addEventListener('click', () => {
    addToCart(pendingItem);
    closeModal();
  });
}

function closeModal() {
  if (bundleModal) bundleModal.classList.remove('active');
  pendingItem = null;
}

// Basic placeholder for your existing cart function
// NOTE: cart.js also defines addToCart(productId, selectedOptions), and it
// loads after app.js, so cart.js's version is the one that actually runs on
// pages that include it. This placeholder only matters if cart.js is missing.
function addToCart(item) {
  console.log("Added to cart:", item);
}