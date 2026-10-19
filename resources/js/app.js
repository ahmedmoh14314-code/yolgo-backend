const navToggle = document.querySelector('[data-nav-toggle]');
const navigation = document.querySelector('[data-nav]');

if (navToggle && navigation) {
    const closeNavigation = () => {
        navToggle.setAttribute('aria-expanded', 'false');
        navigation.classList.remove('is-open');
    };

    navToggle.addEventListener('click', () => {
        const open = navToggle.getAttribute('aria-expanded') === 'true';
        navToggle.setAttribute('aria-expanded', String(!open));
        navigation.classList.toggle('is-open', !open);
    });

    navigation.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeNavigation));
    document.addEventListener('keydown', (event) => event.key === 'Escape' && closeNavigation());
}

document.querySelectorAll('details').forEach((item) => {
    item.addEventListener('toggle', () => {
        if (!item.open) return;
        item.parentElement?.querySelectorAll('details[open]').forEach((sibling) => {
            if (sibling !== item) sibling.removeAttribute('open');
        });
    });
});

if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const revealTargets = document.querySelectorAll('.feature-grid article, .phone, .trust-grid > *, .contact-grid > *');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12 });

    revealTargets.forEach((target, index) => {
        target.classList.add('reveal');
        target.style.setProperty('--reveal-delay', `${Math.min(index % 3, 2) * 90}ms`);
        observer.observe(target);
    });
}
