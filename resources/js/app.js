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
