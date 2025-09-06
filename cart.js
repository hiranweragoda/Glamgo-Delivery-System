// Load cart from localStorage
let cart = JSON.parse(localStorage.getItem('cart')) || [];

// Function to display cart items
function displayCart() {
  const cartItems = document.getElementById('cart-items');
  const cartTotal = document.getElementById('cart-total');
  cartItems.innerHTML = '';
  let total = 0;

  if (cart.length === 0) {
    cartItems.innerHTML = '<p class="text-center text-gray-600">Your cart is empty.</p>';
  } else {
    cart.forEach(item => {
      const itemTotal = item.price * item.quantity;
      total += itemTotal;
      const cartItem = `
        <div class="cart-item flex justify-between items-center">
          <div class="flex items-center">
            <img src="${item.image}" alt="${item.name}" class="w-16 h-16 object-cover rounded">
            <div class="ml-4">
              <h3 class="text-lg font-semibold">${item.name}</h3>
              <p class="text-gray-600">$${item.price.toFixed(2)} x ${item.quantity}</p>
            </div>
          </div>
          <button onclick="removeFromCart(${item.id})" class="text-red-600 hover:underline">Remove</button>
        </div>
      `;
      cartItems.innerHTML += cartItem;
    });
  }
  cartTotal.textContent = total.toFixed(2);
  updateCartCount();
}

// Function to remove item from cart
function removeFromCart(productId) {
  cart = cart.filter(item => item.id !== productId);
  localStorage.setItem('cart', JSON.stringify(cart));
  displayCart();
}

// Function to update cart count in navbar
function updateCartCount() {
  const cartCount = document.getElementById('cart-count');
  const totalItems = cart.reduce((sum, item) => sum + item.quantity, 0);
  cartCount.textContent = totalItems;
}

// Initialize cart on page load
document.addEventListener('DOMContentLoaded', displayCart);