document.addEventListener('DOMContentLoaded', () => {
    const loader = document.querySelector('.loading-overlay');
    const animatedElements = document.querySelectorAll('.fade-in');
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (loader) {
        window.addEventListener('beforeunload', () => loader.classList.add('active'));
        window.addEventListener('load', () => loader.classList.remove('active'));
    }

    animatedElements.forEach((el, index) => {
        if (!prefersReducedMotion) {
            el.style.animationDelay = `${index * 80}ms`;
        } else {
            el.style.animation = 'none';
        }
    });

    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', () => {
            if (loader) {
                loader.classList.add('active');
            }
        });
    });

    const toggles = document.querySelectorAll('[data-toggle-target]');
    toggles.forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const target = document.querySelector(toggle.dataset.toggleTarget);
            const sibling = document.querySelector(toggle.dataset.toggleSibling);
            if (!target || !sibling) {
                return;
            }
            
            // Remove active class from all tabs
            document.querySelectorAll('[data-toggle-target]').forEach(tab => {
                tab.classList.remove('is-active');
            });
            
            // Add active class to clicked tab
            toggle.classList.add('is-active');
            
            // Show target, hide sibling
            target.classList.remove('hidden');
            sibling.classList.add('hidden');
        });
    });

    document.querySelectorAll('[data-progress-bar]').forEach((bar) => {
        const value = parseInt(bar.dataset.progressValue || '0', 10) || 0;
        bar.style.width = `${Math.min(Math.max(value, 0), 100)}%`;
    });

    const revealItems = document.querySelectorAll('.reveal');
    if (revealItems.length > 0 && !prefersReducedMotion) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                }
            });
        }, {
            threshold: 0.1,
        });

        revealItems.forEach((item) => observer.observe(item));
    } else {
        revealItems.forEach((item) => item.classList.add('is-visible'));
    }

    enhanceTableExperience();
    hydrateToast();
});

function enhanceTableExperience() {
    const filterButtons = document.querySelectorAll('[data-filter-btn]');
    const searchInput = document.querySelector('[data-record-search]');
    const tableRows = Array.from(document.querySelectorAll('[data-record-status]'));
    const emptyState = document.querySelector('[data-empty-state]');

    if (filterButtons.length === 0 && !searchInput) {
        return;
    }

    let activeFilter = 'all';
    let query = '';

    const applyFilters = () => {
        let visibleCount = 0;
        const lowerQuery = query.trim().toLowerCase();

        tableRows.forEach((row) => {
            const status = row.dataset.recordStatus;
            const searchable = row.dataset.recordSearch || '';
            const matchesFilter = activeFilter === 'all' || status === activeFilter;
            const matchesQuery = lowerQuery === '' || searchable.includes(lowerQuery);

            if (matchesFilter && matchesQuery) {
                row.classList.remove('hidden', 'is-dimmed');
                visibleCount += 1;
            } else {
                row.classList.add('hidden');
            }
        });

        if (emptyState) {
            emptyState.classList.toggle('hidden', visibleCount > 0);
        }
    };

    filterButtons.forEach((button) => {
        button.addEventListener('click', () => {
            filterButtons.forEach((btn) => btn.classList.remove('is-active'));
            button.classList.add('is-active');
            activeFilter = button.dataset.filterBtn || 'all';
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', (event) => {
            query = event.target.value;
            applyFilters();
        });
    }

    applyFilters();
}

function hydrateToast() {
    const toast = document.querySelector('.toast');
    const toastTrigger = document.querySelector('[data-toast-message]');
    if (!toast || !toastTrigger) {
        return;
    }

    const message = toastTrigger.dataset.toastMessage;
    const tone = toastTrigger.dataset.toastTone || 'success';
    if (!message) {
        return;
    }

    toast.textContent = message;
    toast.classList.add('toast-' + tone, 'is-visible');

    const hideToast = () => {
        toast.classList.remove('is-visible');
    };

    const timeoutId = setTimeout(hideToast, 5200);

    toast.addEventListener('click', () => {
        hideToast();
        clearTimeout(timeoutId);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            hideToast();
            clearTimeout(timeoutId);
        }
    }, { once: true });
}
