(function () {
    const paidModal = document.getElementById('paid-modal');
    const unpaidModal = document.getElementById('unpaid-modal');
    if (!paidModal || !unpaidModal) {
        return;
    }

    const paidId = document.getElementById('paid-invoice-id');
    const paidReturn = document.getElementById('paid-return');
    const paidLead = document.getElementById('paid-modal-lead');
    const paidDate = document.getElementById('paid-at');
    const paidReceipt = document.getElementById('paid-receipt');
    const unpaidId = document.getElementById('unpaid-invoice-id');
    const unpaidReturn = document.getElementById('unpaid-return');
    const unpaidLead = document.getElementById('unpaid-modal-lead');
    const unpaidReason = document.getElementById('unpaid-reason');
    const returnTarget = window.location.pathname.endsWith('/index.php') ? 'index' : 'view';
    const today = paidDate ? paidDate.value : '';

    function openModal(modal, focusEl) {
        modal.hidden = false;
        document.body.classList.add('modal-open');
        if (focusEl) {
            focusEl.focus();
        }
    }

    function closeModals() {
        paidModal.hidden = true;
        unpaidModal.hidden = true;
        document.body.classList.remove('modal-open');
    }

    document.querySelectorAll('[data-open-paid]').forEach((button) => {
        button.addEventListener('click', () => {
            const number = button.getAttribute('data-number') || '';
            paidId.value = button.getAttribute('data-id') || '';
            paidReturn.value = returnTarget;
            paidLead.textContent = number
                ? 'Record the payment for invoice ' + number + '.'
                : 'Record the payment date and upload the receipt if you have one.';
            if (paidDate) {
                paidDate.value = today;
            }
            if (paidReceipt) {
                paidReceipt.value = '';
            }
            openModal(paidModal, paidDate);
        });
    });

    document.querySelectorAll('[data-open-unpaid]').forEach((button) => {
        button.addEventListener('click', () => {
            const number = button.getAttribute('data-number') || '';
            unpaidId.value = button.getAttribute('data-id') || '';
            unpaidReturn.value = returnTarget;
            unpaidLead.textContent = number
                ? 'Invoice ' + number + ' will be unlocked for editing. Enter why it is being marked unpaid.'
                : 'This unlocks the invoice so it can be edited again.';
            if (unpaidReason) {
                unpaidReason.value = '';
            }
            openModal(unpaidModal, unpaidReason);
        });
    });

    document.querySelectorAll('[data-close-modal]').forEach((button) => {
        button.addEventListener('click', closeModals);
    });

    [paidModal, unpaidModal].forEach((modal) => {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModals();
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && (!paidModal.hidden || !unpaidModal.hidden)) {
            closeModals();
        }
    });
})();
