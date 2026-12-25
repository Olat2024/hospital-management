import Swal from 'sweetalert2';

const brandPrimary = () => {
    if (typeof window === 'undefined') {
        return '#0f766e';
    }

    return getComputedStyle(document.documentElement)
        .getPropertyValue('--brand-primary')
        .trim() || '#0f766e';
};

export const confirmAction = ({
    title,
    text,
    confirmButtonText = 'Continue',
    icon = 'warning',
}) => Swal.fire({
    title,
    text,
    icon,
    showCancelButton: true,
    confirmButtonText,
    cancelButtonText: 'Cancel',
    confirmButtonColor: brandPrimary(),
    cancelButtonColor: '#64748b',
    reverseButtons: true,
    focusCancel: true,
    backdrop: 'rgba(15, 23, 42, 0.5)',
    customClass: {
        popup: 'clinical-swal-popup',
        title: 'clinical-swal-title',
        htmlContainer: 'clinical-swal-html',
        confirmButton: 'clinical-swal-confirm',
        cancelButton: 'clinical-swal-cancel',
    },
}).then((result) => result.isConfirmed);

export const showToast = (title, icon = 'success') => Swal.fire({
    toast: true,
    position: 'top-end',
    icon,
    title,
    showConfirmButton: false,
    timer: 3800,
    timerProgressBar: true,
    customClass: {
        popup: 'clinical-swal-popup',
    },
});
