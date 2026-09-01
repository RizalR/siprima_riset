const CSRF_TOKEN = (window.CSRF_TOKEN || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
// Manajemen Operator - JavaScript

let deleteOperatorId = null;
let isEditMode = false;
let currentOperatorData = {};

// Tampilkan notifikasi
function showNotification(message, type = 'success') {
    const notification = document.getElementById('notification');
    const notificationMessage = document.getElementById('notification-message');
    
    if (!notification || !notificationMessage) return;
    
    notificationMessage.textContent = message;
    notification.className = `alert alert-dismissible fade alert-${type}`;
    
    // Remove existing show class and add it after a delay for animation
    notification.classList.remove('show');
    setTimeout(() => {
        notification.classList.add('show');
    }, 10);
    
    // Auto hide after 5 seconds
    setTimeout(() => {
        closeNotification();
    }, 5000);
}

// Tutup notifikasi
function closeNotification() {
    const notification = document.getElementById('notification');
    if (notification) {
        notification.classList.remove('show');
    }
}

// Buka modal untuk tambah/edit
function openModal(mode, id = null) {
    const modal = document.getElementById('operatorModal');
    const modalTitle = document.getElementById('modalTitle');
    const form = document.getElementById('operatorForm');
    
    if (!modal || !modalTitle || !form) return;
    
    // Reset form
    form.reset();
    resetKecamatanCheckboxes();
    updateSelectedTags();
    
    if (mode === 'add') {
        isEditMode = false;
        modalTitle.textContent = 'Tambah Operator Baru';
        
        // Reset hidden fields
        document.getElementById('operatorId').value = '';
        
        // Enable NIK field
        const nikField = document.getElementById('nik');
        if (nikField) {
            nikField.removeAttribute('readonly');
            nikField.style.backgroundColor = 'white';
        }
        
        const nikHelp = document.getElementById('nikHelp');
        if (nikHelp) nikHelp.style.display = 'none';
        
        // Show password fields as required
        const passwordField = document.getElementById('password');
        const confirmPasswordField = document.getElementById('confirm_password');
        if (passwordField) passwordField.setAttribute('required', 'required');
        if (confirmPasswordField) confirmPasswordField.setAttribute('required', 'required');
        
        document.getElementById('passwordHint').textContent = '*';
        document.getElementById('confirmHint').textContent = '*';
        
        // Reset role to operator
        document.getElementById('role').value = 'operator';
        toggleKecamatan();
        
    } else if (mode === 'edit' && id) {
        isEditMode = true;
        modalTitle.textContent = 'Edit Data Operator';
        
        // Load operator data
        loadOperatorData(id);
    }
    
    // Tampilkan modal
    modal.style.display = 'block';
    setTimeout(() => {
        modal.classList.add('show');
    }, 10);
}

// Tutup modal
function closeModal() {
    const modal = document.getElementById('operatorModal');
    if (modal) {
        modal.classList.remove('show');
        setTimeout(() => {
            modal.style.display = 'none';
        }, 300);
    }
}

// Reset semua checkbox kecamatan
function resetKecamatanCheckboxes() {
    document.querySelectorAll('.kecamatan-checkbox').forEach(checkbox => {
        checkbox.checked = false;
    });
}

// Toggle kecamatan field berdasarkan role
function toggleKecamatan() {
    const role = document.getElementById('role');
    const kecamatanGroup = document.getElementById('kecamatanGroup');
    
    if (role && kecamatanGroup) {
        if (role.value === 'admin') {
            kecamatanGroup.style.display = 'none';
            resetKecamatanCheckboxes();
        } else {
            kecamatanGroup.style.display = 'block';
        }
    }
}

// Pilih semua kecamatan
function selectAllKecamatan() {
    document.querySelectorAll('.kecamatan-checkbox').forEach(checkbox => {
        checkbox.checked = true;
    });
    updateSelectedTags();
}

// Hapus semua pilihan kecamatan
function deselectAllKecamatan() {
    resetKecamatanCheckboxes();
    updateSelectedTags();
}

// Update selected kecamatan tags display
function updateSelectedTags() {
    const checkboxes = document.querySelectorAll('.kecamatan-checkbox:checked');
    const tagsContainer = document.getElementById('selectedKecamatanTags');
    
    if (!tagsContainer) return;
    
    tagsContainer.innerHTML = '';
    
    if (checkboxes.length === 0) {
        const emptyMessage = document.createElement('div');
        emptyMessage.className = 'text-muted small';
        emptyMessage.textContent = 'Belum ada kecamatan yang dipilih';
        tagsContainer.appendChild(emptyMessage);
        return;
    }
    
    checkboxes.forEach(checkbox => {
        const kecId = checkbox.value;
        const kecName = kecamatanById && kecamatanById[kecId] ? kecamatanById[kecId] : `Kecamatan ID: ${kecId}`;
        
        const tag = document.createElement('span');
        tag.className = 'badge';
        tag.innerHTML = `
            ${kecName}
            <span class="remove-tag" onclick="removeKecamatanTag(${kecId})">
                <i class="fas fa-times"></i>
            </span>
        `;
        tagsContainer.appendChild(tag);
    });
}

// Remove kecamatan tag
function removeKecamatanTag(kecId) {
    const checkbox = document.querySelector(`.kecamatan-checkbox[value="${kecId}"]`);
    if (checkbox) {
        checkbox.checked = false;
        updateSelectedTags();
    }
}

// Load operator data untuk edit
function loadOperatorData(id) {
    // Show loading state
    const submitBtn = document.getElementById('submitBtn');
    const submitText = document.getElementById('submitText');
    const submitSpinner = document.getElementById('submitSpinner');
    
    if (!submitBtn) return;
    
    submitBtn.disabled = true;
    if (submitText) submitText.style.display = 'none';
    if (submitSpinner) submitSpinner.style.display = 'inline-block';
    
    fetch(`get_operator.php?id=${id}`)
        .then(response => {
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                throw new TypeError('Response bukan JSON');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                currentOperatorData = data.data;
                populateForm(data.data);
            } else {
                showNotification(data.message || 'Gagal memuat data operator', 'danger');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showNotification('Terjadi kesalahan saat memuat data. Pastikan file get_operator.php ada.', 'danger');
        })
        .finally(() => {
            // Reset button state
            submitBtn.disabled = false;
            if (submitText) submitText.style.display = 'inline';
            if (submitSpinner) submitSpinner.style.display = 'none';
        });
}

// Isi form dengan data operator
function populateForm(data) {
    if (!data) return;
    
    document.getElementById('operatorId').value = data.id || '';
    document.getElementById('nama').value = data.nama || '';
    document.getElementById('nik').value = data.nik || '';
    document.getElementById('no_hp').value = data.no_hp || '';
    document.getElementById('email').value = data.email || '';
    document.getElementById('role').value = data.role || 'operator';
    document.getElementById('is_active').value = data.is_active || '1';
    document.getElementById('alamat').value = data.alamat || '';
    
    // Handle NIK field (readonly in edit mode)
    const nikField = document.getElementById('nik');
    if (nikField) {
        nikField.setAttribute('readonly', 'readonly');
        nikField.style.backgroundColor = '#f8f9fa';
    }
    document.getElementById('nikHelp').style.display = 'block';
    
    // Handle password fields (optional in edit mode)
    document.getElementById('password').removeAttribute('required');
    document.getElementById('confirm_password').removeAttribute('required');
    document.getElementById('passwordHint').textContent = '(biarkan kosong jika tidak ingin mengubah)';
    document.getElementById('confirmHint').textContent = '(biarkan kosong jika tidak ingin mengubah)';
    
    // Handle kecamatan tugas
    toggleKecamatan();
    
    // Reset checkbox terlebih dahulu
    resetKecamatanCheckboxes();
    
    let kecamatanIds = [];
    if (data.role === 'operator') {
        if (data.kecamatan_ids && Array.isArray(data.kecamatan_ids)) {
            kecamatanIds = data.kecamatan_ids;
        } else if (data.kecamatan_tugas) {
            try {
                const kecData = JSON.parse(data.kecamatan_tugas);
                if (Array.isArray(kecData) && kecData.length > 0) {
                    kecData.forEach(kecName => {
                        const foundKec = Object.keys(kecamatanById).find(id => kecamatanById[id] === kecName);
                        if (foundKec) {
                            kecamatanIds.push(foundKec);
                        }
                    });
                }
            } catch (e) {
                console.log('Tidak bisa parse kecamatan_tugas');
            }
        }
    }
    
    // Check checkbox berdasarkan kecamatanIds
    kecamatanIds.forEach(kecId => {
        const checkbox = document.querySelector(`.kecamatan-checkbox[value="${kecId}"]`);
        if (checkbox) {
            checkbox.checked = true;
        }
    });
    
    updateSelectedTags();
}

// Submit form tambah/edit
document.getElementById('operatorForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    formData.append('csrf_token', CSRF_TOKEN);
    const submitBtn = document.getElementById('submitBtn');
    const submitText = document.getElementById('submitText');
    const submitSpinner = document.getElementById('submitSpinner');
    
    if (!submitBtn) return;
    
    // Validasi password jika add mode
    if (!isEditMode) {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirm_password').value;
        
        if (password.length < 6) {
            showNotification('Password minimal 6 karakter', 'danger');
            return;
        }
        
        if (password !== confirmPassword) {
            showNotification('Password dan konfirmasi password tidak sama', 'danger');
            return;
        }
    }
    
    // Validasi password jika edit mode dan password diisi
    if (isEditMode) {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirm_password').value;
        
        if (password && password.length < 6) {
            showNotification('Password minimal 6 karakter', 'danger');
            return;
        }
        
        if (password && password !== confirmPassword) {
            showNotification('Password dan konfirmasi password tidak sama', 'danger');
            return;
        }
    }
    
    // Validasi kecamatan jika role operator
    const role = document.getElementById('role').value;
    if (role === 'operator') {
        const checkedBoxes = document.querySelectorAll('.kecamatan-checkbox:checked');
        if (checkedBoxes.length === 0) {
            showNotification('Pilih minimal satu kecamatan untuk operator', 'danger');
            return;
        }
    }
    
    // Show loading state
    submitBtn.disabled = true;
    if (submitText) submitText.style.display = 'none';
    if (submitSpinner) submitSpinner.style.display = 'inline-block';
    
    // Kirim data ke server
    fetch('save_operator.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            throw new TypeError('Response bukan JSON');
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            showNotification(data.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 1500);
        } else {
            showNotification(data.message || 'Terjadi kesalahan', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('Terjadi kesalahan saat menyimpan data. Pastikan file save_operator.php ada.', 'danger');
    })
    .finally(() => {
        // Reset button state
        submitBtn.disabled = false;
        if (submitText) submitText.style.display = 'inline';
        if (submitSpinner) submitSpinner.style.display = 'none';
    });
});

// Konfirmasi hapus operator
function confirmDelete(id, name) {
    deleteOperatorId = id;
    const deleteMessage = document.getElementById('deleteMessage');
    if (deleteMessage) {
        deleteMessage.textContent = `Apakah Anda yakin ingin menghapus operator "${name}"?`;
    }
    
    // Buka modal hapus
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) {
        deleteModal.style.display = 'block';
        setTimeout(() => {
            deleteModal.classList.add('show');
        }, 10);
    }
}

// Tutup modal hapus
function closeDeleteModal() {
    deleteOperatorId = null;
    const modal = document.getElementById('deleteModal');
    if (modal) {
        modal.classList.remove('show');
        setTimeout(() => {
            modal.style.display = 'none';
        }, 300);
    }
}

// Hapus operator
function deleteOperator() {
    if (!deleteOperatorId) return;
    
    const deleteBtn = document.querySelector('#deleteModal .btn-danger');
    const deleteSpinner = document.getElementById('deleteSpinner');
    const deleteText = deleteBtn ? deleteBtn.querySelector('span:first-child') : null;
    
    // Show loading state
    if (deleteBtn) deleteBtn.disabled = true;
    if (deleteText) deleteText.style.display = 'none';
    if (deleteSpinner) deleteSpinner.style.display = 'inline-block';
    
    // Kirim permintaan hapus
    fetch('delete_operator.php', {
        method: 'POST',
        headers: {\n            'Content-Type': 'application/json',\n            'X-CSRF-Token': CSRF_TOKEN,\n        },
        body: JSON.stringify({ id: deleteOperatorId })
    })
    .then(response => {
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            throw new TypeError('Response bukan JSON');
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            showNotification(data.message, 'success');
            closeDeleteModal();
            
            // Remove row from table
            const row = document.querySelector(`tr[data-id="${deleteOperatorId}"]`);
            if (row) {
                row.style.backgroundColor = '#ffebee';
                setTimeout(() => {
                    row.remove();
                    updateRowNumbers();
                }, 500);
            } else {
                setTimeout(() => {
                    window.location.reload();
                }, 1500);
            }
        } else {
            showNotification(data.message || 'Gagal menghapus operator', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('Terjadi kesalahan saat menghapus data. Pastikan file delete_operator.php ada.', 'danger');
    })
    .finally(() => {
        // Reset button state
        if (deleteBtn) deleteBtn.disabled = false;
        if (deleteText) deleteText.style.display = 'inline';
        if (deleteSpinner) deleteSpinner.style.display = 'none';
    });
}

// Tutup modal logout
function closeLogoutModal() {
    const modal = document.getElementById('logoutModal');
    if (modal) {
        modal.classList.remove('show');
        setTimeout(() => {
            modal.style.display = 'none';
        }, 300);
    }
}

// Update nomor urut tabel setelah hapus
function updateRowNumbers() {
    const rows = document.querySelectorAll('table tbody tr');
    rows.forEach((row, index) => {
        const firstCell = row.querySelector('td:first-child');
        if (firstCell) {
            firstCell.textContent = index + 1;
        }
    });
}

// Format NIK input
document.getElementById('nik')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '');
});

// Format no HP input
document.getElementById('no_hp')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '');
});

// Event listener untuk checkbox kecamatan
document.addEventListener('change', function(e) {
    if (e.target && e.target.classList.contains('kecamatan-checkbox')) {
        updateSelectedTags();
    }
});

// Initialize when page loads
document.addEventListener('DOMContentLoaded', function() {
    // Initialize kecamatan toggle
    const roleSelect = document.getElementById('role');
    if (roleSelect) {
        toggleKecamatan();
        roleSelect.addEventListener('change', toggleKecamatan);
    }
});

// Mobile menu toggle
window.addEventListener('resize', function() {
    if (window.innerWidth <= 768) {
        const menuToggle = document.querySelector('.menu-toggle');
        if (!menuToggle) {
            const menuToggleBtn = document.createElement('button');
            menuToggleBtn.className = 'menu-toggle';
            menuToggleBtn.innerHTML = '<i class="fas fa-bars"></i>';
            menuToggleBtn.onclick = function() {
                document.getElementById('sidebar').classList.toggle('open');
            };
            document.body.appendChild(menuToggleBtn);
        }
    }
});
