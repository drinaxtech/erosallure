document.addEventListener('click', event => {
    for (const menu of document.querySelectorAll('[data-ea-category-menu][open]')) {
        if (!menu.contains(event.target)) menu.open = false;
    }
});
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const menu = event.target.closest('[data-ea-category-menu][open]');
    if (menu) {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
});
