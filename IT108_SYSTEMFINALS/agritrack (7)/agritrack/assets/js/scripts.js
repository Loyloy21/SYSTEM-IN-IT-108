// ============================================
//   CLEAN & SIMPLE SCRIPTS
// ============================================

// DataTables Initialization
function initDataTable(selector) {
	if (!window.jQuery || !$(selector).length) {
		return;
	}
	
	try {
		const $table = $(selector);
		
		setTimeout(function() {
			try {
				if ($.fn.DataTable.isDataTable(selector)) {
					$table.DataTable().destroy();
				}
				
				const headerCols = $table.find('thead tr:first th').length;
				if (headerCols === 0) {
					return;
				}
				
				const tbodyRows = $table.find('tbody tr');
				let allRowsValid = true;
				
				tbodyRows.each(function() {
					const $row = $(this);
					const rowCols = $row.find('td').length;
					const hasColspan = $row.find('td[colspan]').length > 0;
					
					if (hasColspan && rowCols === 1) {
						const colspan = parseInt($row.find('td').attr('colspan') || '0');
						if (colspan !== headerCols) {
							allRowsValid = false;
						}
					} else if (rowCols > 0 && rowCols !== headerCols) {
						allRowsValid = false;
					}
				});
				
				if (allRowsValid) {
					$table.DataTable({ 
						pageLength: 10, 
						lengthMenu: [5,10,25,50,100],
						responsive: true,
						order: [],
						language: {
							emptyTable: "No data available in table"
						}
					});
				}
			} catch(e) {
				console.error('DataTable error:', e);
			}
		}, 150);
	} catch(e) {
		console.error('DataTable setup error:', e);
	}
}

// Export to CSV
function exportTableToCSV(tableId, filename) {
	const rows = document.querySelectorAll(`#${tableId} tr`);
	let csv = [];
	rows.forEach(row => {
		const cols = row.querySelectorAll('th, td');
		let rowData = [];
		cols.forEach(col => {
			let text = col.innerText.replace(/"/g, '""');
			if (text.includes(',') || text.includes('"') || text.includes('\n')) text = `"${text}"`;
			rowData.push(text);
		});
		csv.push(rowData.join(','));
	});
	const blob = new Blob([csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
	const link = document.createElement('a');
	link.href = URL.createObjectURL(blob);
	link.download = filename;
	link.click();
	URL.revokeObjectURL(link.href);
}

// Export to PDF
function exportTableToPDF(tableId, filename, title) {
	const { jsPDF } = window.jspdf;
	const doc = new jsPDF('p','pt');
	doc.setFontSize(14);
	doc.text(title || 'Report', 40, 40);
	doc.autoTable({ html: `#${tableId}`, startY: 60 });
	doc.save(filename);
}

// Simple Alert Functions
function alertSuccess(message) { 
	if (typeof Swal !== 'undefined') {
		Swal.fire({ icon:'success', title:'Success', text:message, timer:1400, showConfirmButton:false });
	} else {
		alert(message);
	}
}

function alertError(message) { 
	if (typeof Swal !== 'undefined') {
		Swal.fire({ icon:'error', title:'Error', text:message });
	} else {
		alert(message);
	}
}

// Toast Notification
function showToast(message, type = 'success', duration = 3000) {
	const toastContainer = document.getElementById('toast-container') || createToastContainer();
	const toast = document.createElement('div');
	toast.className = `toast align-items-center text-white bg-${type} border-0`;
	toast.setAttribute('role', 'alert');
	
	const icon = type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-triangle' : 'info-circle';
	toast.innerHTML = `
		<div class="d-flex">
			<div class="toast-body">
				<i class="bi bi-${icon} me-2"></i>${message}
			</div>
			<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
		</div>
	`;
	
	toastContainer.appendChild(toast);
	if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
		const bsToast = new bootstrap.Toast(toast, { delay: duration });
		bsToast.show();
		toast.addEventListener('hidden.bs.toast', () => toast.remove());
	}
}

function createToastContainer() {
	const container = document.createElement('div');
	container.id = 'toast-container';
	container.className = 'toast-container position-fixed top-0 end-0 p-3';
	container.style.zIndex = '9999';
	document.body.appendChild(container);
	return container;
}

// Loading Spinner
function showLoading(element) {
	if (!element) return;
	const spinner = document.createElement('div');
	spinner.className = 'spinner-border spinner-border-sm me-2';
	spinner.setAttribute('role', 'status');
	spinner.innerHTML = '<span class="visually-hidden">Loading...</span>';
	
	if (element.tagName === 'BUTTON' || element.tagName === 'A') {
		element.disabled = true;
		const originalHTML = element.innerHTML;
		element.dataset.originalHTML = originalHTML;
		element.innerHTML = spinner.outerHTML + ' Loading...';
	} else {
		element.innerHTML = spinner.outerHTML + ' Loading...';
	}
}

function hideLoading(element) {
	if (!element) return;
	if (element.tagName === 'BUTTON' || element.tagName === 'A') {
		element.disabled = false;
		if (element.dataset.originalHTML) {
			element.innerHTML = element.dataset.originalHTML;
			delete element.dataset.originalHTML;
		}
	}
}

// Form Validation
function validateForm(formId) {
	const form = document.getElementById(formId);
	if (!form) return false;
	
	let isValid = true;
	const requiredFields = form.querySelectorAll('[required]');
	
	requiredFields.forEach(field => {
		field.classList.remove('is-invalid', 'is-valid');
		
		if (!field.value.trim()) {
			field.classList.add('is-invalid');
			isValid = false;
		} else {
			field.classList.add('is-valid');
		}
	});
	
	return isValid;
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
	// DataTables will be initialized by individual pages if needed
	// No other JavaScript interference
});
