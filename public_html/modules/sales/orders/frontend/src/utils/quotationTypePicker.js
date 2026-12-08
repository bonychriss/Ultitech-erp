/**
 * Roadmaster create-flow: pick truck vs spare quotation.
 * @param {{ truckUrl?: string, spareUrl?: string }} urls
 */
export function pickQuotationType(urls = {}) {
  const truckUrl = urls.truckUrl || 'create.php?mode=new&type=truck';
  const spareUrl = urls.spareUrl || 'create.php?mode=new&type=spare';

  if (typeof window.Swal === 'undefined') {
    window.location.href = spareUrl;
    return;
  }

  window.Swal.fire({
    title: 'New quotation',
    html: `
      <div class="qt-type-picker" role="group" aria-label="Quotation type">
        <button type="button" class="qt-type-picker__option qt-type-picker__option--truck" data-qt-pick="truck">
          <span class="qt-type-picker__icon" aria-hidden="true"><i class="fas fa-truck"></i></span>
          <span class="qt-type-picker__label">Truck quote</span>
        </button>
        <button type="button" class="qt-type-picker__option qt-type-picker__option--spare" data-qt-pick="spare">
          <span class="qt-type-picker__icon" aria-hidden="true"><i class="fas fa-cogs"></i></span>
          <span class="qt-type-picker__label">Spare parts quote</span>
        </button>
      </div>
    `,
    showConfirmButton: false,
    showCancelButton: true,
    cancelButtonText: 'Cancel',
    buttonsStyling: false,
    customClass: {
      popup: 'qt-type-picker-swal',
      title: 'qt-type-picker-swal__title',
      htmlContainer: 'qt-type-picker-swal__html',
      actions: 'qt-type-picker-swal__actions',
      cancelButton: 'qt-type-picker-swal__cancel',
    },
    didOpen: (popup) => {
      popup.querySelectorAll('[data-qt-pick]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const pick = String(btn.getAttribute('data-qt-pick') || '');
          window.Swal.close();
          window.location.href = pick === 'truck' ? truckUrl : spareUrl;
        });
      });
    },
  });
}
