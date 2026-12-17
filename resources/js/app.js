//
const themeButtons = document.querySelectorAll('[data-theme-toggle]');
const updateThemeControls = () => {
    const dark = document.documentElement.classList.contains('dark');
    themeButtons.forEach((button) => {
        button.setAttribute('aria-pressed', String(dark));
        button.setAttribute('aria-label', `Switch to ${dark ? 'light' : 'dark'} theme`);
        const label = button.querySelector('[data-theme-label]');
        if (label) label.textContent = dark ? 'Dark mode' : 'Light mode';
    });
};

updateThemeControls();
themeButtons.forEach((button) => button.addEventListener('click', () => {
    const dark = !document.documentElement.classList.contains('dark');
    document.documentElement.classList.toggle('dark', dark);
    try { localStorage.setItem('ccfms-theme', dark ? 'dark' : 'light'); } catch (_) { /* Theme still works for this page. */ }
    updateThemeControls();
}));

const navigation = document.querySelector('#staff-navigation');
const navigationToggle = document.querySelector('[data-navigation-toggle]');
const navigationClose = document.querySelector('[data-navigation-close]');
const navigationBackdrop = document.querySelector('[data-navigation-backdrop]');
const pageContent = navigationToggle?.closest('main')?.querySelector('[data-page-content]');
const desktopNavigation = window.matchMedia('(min-width: 64rem)');

if (navigation && navigationToggle && navigationBackdrop) {
    const setNavigationOpen = (open, { restoreFocus = open } = {}) => {
        if (desktopNavigation.matches) open = false;

        navigation.classList.toggle('-translate-x-full', !open);
        navigation.classList.toggle('translate-x-0', open);
        navigation.inert = !open && !desktopNavigation.matches;
        navigation.setAttribute('aria-hidden', String(!open && !desktopNavigation.matches));
        navigationToggle.setAttribute('aria-expanded', String(open));
        navigationToggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
        navigationBackdrop.classList.toggle('hidden', !open);
        if (pageContent) pageContent.inert = open;
        document.body.classList.toggle('mobile-nav-open', open);

        if (open) navigationClose?.focus();
        else if (restoreFocus && !desktopNavigation.matches) navigationToggle.focus();
    };

    navigationToggle.addEventListener('click', () => {
        setNavigationOpen(navigationToggle.getAttribute('aria-expanded') !== 'true');
    });
    navigationClose?.addEventListener('click', () => setNavigationOpen(false));
    navigationBackdrop.addEventListener('click', () => setNavigationOpen(false));
    navigation.querySelectorAll('nav a').forEach((link) => {
        link.addEventListener('click', () => setNavigationOpen(false, { restoreFocus: false }));
    });
    document.addEventListener('keydown', (event) => {
        if (navigationToggle.getAttribute('aria-expanded') !== 'true') return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setNavigationOpen(false);
        } else if (event.key === 'Tab') {
            const focusable = [...navigation.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')];
            const first = focusable[0];
            const last = focusable.at(-1);
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first?.focus();
            }
        }
    });
    desktopNavigation.addEventListener('change', () => setNavigationOpen(false, { restoreFocus: false }));
    setNavigationOpen(false, { restoreFocus: false });
}

const departmentCreateForm = document.querySelector('#department-create-form');
const duplicateNameDialog = document.querySelector('[data-duplicate-name-dialog]');
const duplicateNameToken = departmentCreateForm?.querySelector('[data-duplicate-name-confirmation-token]');
const duplicateNameProceed = document.querySelector('[data-duplicate-name-proceed]');
const duplicateNameCancel = document.querySelector('[data-duplicate-name-cancel]');

if (duplicateNameDialog) {
    duplicateNameDialog.showModal();
    duplicateNameCancel?.addEventListener('click', () => duplicateNameDialog.close());
    duplicateNameDialog.addEventListener('close', () => document.querySelector('#department-name')?.focus());
}

duplicateNameProceed?.addEventListener('click', () => {
    if (duplicateNameToken) duplicateNameToken.value = duplicateNameProceed.dataset.confirmationToken || '';
});

departmentCreateForm?.addEventListener('submit', (event) => {
    if (departmentCreateForm.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    departmentCreateForm.dataset.submitting = 'true';
    departmentCreateForm.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = true; });
    if (event.submitter instanceof HTMLButtonElement) event.submitter.disabled = true;
});

document.querySelectorAll('[data-department-role]').forEach((roleSelect) => {
    const form = roleSelect.closest('form');
    const field = form?.querySelector('[data-department-field]');
    const picker = field?.querySelector('[data-department-picker]');
    const department = field?.querySelector('[data-department-select]');
    const note = field?.querySelector('[data-department-note]');
    const lockedDepartment = field?.querySelector('[data-department-locked]');
    const lockedValue = lockedDepartment?.querySelector('[data-locked-department]');
    if (!field || !department) return;

    const updateDepartmentField = () => {
        const role = roleSelect.value;
        const locked = role === 'cr' || role === 'super_admin';
        if (picker) picker.hidden = locked;
        department.disabled = locked;
        if (role === 'cr') {
            department.value = '';
            if (lockedDepartment) lockedDepartment.hidden = false;
            if (lockedValue) lockedValue.textContent = lockedDepartment.dataset.crName || 'Customer Relations';
            if (note) note.textContent = 'Customer Relations department is assigned automatically for this role.';
        } else if (role === 'super_admin') {
            department.value = '';
            if (lockedDepartment) lockedDepartment.hidden = false;
            if (lockedValue) lockedValue.textContent = 'None';
            if (note) note.textContent = 'Super Admin accounts do not have a department.';
        } else {
            if (lockedDepartment) lockedDepartment.hidden = true;
            if (note) note.textContent = 'A department is required. New assignments must use an active department.';
        }
    };

    roleSelect.addEventListener('change', updateDepartmentField);
    updateDepartmentField();
});
