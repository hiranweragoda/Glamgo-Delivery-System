window.addEventListener('scroll', function() {
    const navbar = document.getElementById('navbar');
    if (window.scrollY > 50) {
        navbar.classList.add('sticky');
    } else {
        navbar.classList.remove('sticky');
    }
});

function validateContactForm() {
    const name = document.forms[0].name.value;
    const email = document.forms[0].email.value;
    const message = document.forms[0].message.value;

    if (name.length < 2) {
        alert('Name must be at least 2 characters long');
        return false;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        alert('Please enter a valid email');
        return false;
    }
    if (message.length < 10) {
        alert('Message must be at least 10 characters long');
        return false;
    }
    return true;
}

function validateLoginForm() {
    const username = document.forms[0].username.value;
    const password = document.forms[0].password.value;

    if (username.length < 3) {
        alert('Username must be at least 3 characters long');
        return false;
    }
    if (password.length < 6) {
        alert('Password must be at least 6 characters long');
        return false;
    }
    return true;
}

function validateSignupForm() {
    const username = document.forms[1].username.value;
    const email = document.forms[1].email.value;
    const password = document.forms[1].password.value;

    if (username.length < 3) {
        alert('Username must be at least 3 characters long');
        return false;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        alert('Please enter a valid email');
        return false;
    }
    if (password.length < 6) {
        alert('Password must be at least 6 characters long');
        return false;
    }
    return true;
}