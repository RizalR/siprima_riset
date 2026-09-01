const CSRF_TOKEN = (window.CSRF_TOKEN || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
// Data untuk JavaScript - akan diisi dari HTML
let allKuaData = [];
let allKecamatanData = [];
let operatorKecamatanIds = {};
let operatorKuaIds = {};

// === GLOBAL VARIABLES ===
let currentUserId = null;
let currentUserName = null;
let currentUserRole = null;

// === INITIALIZATION ===
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, initializing...');

    // Initialize sidebar toggle
    initSidebar();

    // Initialize logout modal
    initLogoutModal();

    // Initialize user modal
    initUserModal();

    // Initialize delete modal
    initDeleteModal();

    // Initialize form validation
    initFormValidation();

    console.log('Initialization complete');
});

// === SIDEBAR FUNCTIONS ===
function initSidebar() {
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');

    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) &&
                    !menuToggle.contains(event.target) &&
                    sidebar.classList.contains('open')) {
                    sidebar.classList.remove('open');
                }
            }
        });
    }
}

// === LOGOUT MODAL FUNCTIONS ===
function initLogoutModal() {
    const logoutBtn = document.getElementById('logoutBtn');
    const logoutBtn2 = document.getElementById('logoutBtn2');
    const logoutModal = document.getElementById('logoutModal');
    const confirmLogout = document.getElementById('confirmLogout');
    const cancelLogout = document.getElementById('cancelLogout');

    function showLogoutModal() {
        if (logoutModal) logoutModal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function hideLogoutModal() {
        if (logoutModal) logoutModal.classList.remove('show');
        document.body.style.overflow = '';
    }

    if (logoutBtn) logoutBtn.addEventListener('click', showLogoutModal);
    if (logoutBtn2) logoutBtn2.addEventListener('click', showLogoutModal);

    if (confirmLogout) {
        confirmLogout.addEventListener('click', function() {
            window.location.href = '../logout.php';
        });
    }

    if (cancelLogout) cancelLogout.addEventListener('click', hideLogoutModal);

    // Close modal when clicking outside
    if (logoutModal) {
        logoutModal.addEventListener('click', function(event) {
            if (event.target === logoutModal) hideLogoutModal();
        });
    }

    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && logoutModal && logoutModal.classList.contains('show')) {
            hideLogoutModal();
        }
    });
}

// === DELETE FUNCTIONS ===
function confirmDelete(id, name, role = 'user') {
    currentUserId = id;
    currentUserName = name;
    currentUserRole = role;

    // Tampilkan modal konfirmasi dengan info tambahan
    let message = `Apakah Anda yakin ingin menghapus pengguna <strong>"${name}"</strong>?`;

    if (role === 'operator') {
        message += '<br><small class="text-danger">*Operator akan kehilangan semua akses kecamatan dan KUA tugas</small>';
    } else if (role === 'admin') {
        message += '<br><small class="text-danger">*Hati-hati! Admin memiliki akses penuh ke sistem</small>';
    }

    const deleteMessage = document.getElementById('deleteMessage');
    if (deleteMessage) {
        deleteMessage.innerHTML = message;
    }

    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) {
        deleteModal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
}

// === INIT DELETE MODAL ===
function initDeleteModal() {
    const deleteModal = document.getElementById('deleteModal');
    const deleteBtn = document.getElementById('deleteBtn');

    if (!deleteModal || !deleteBtn) {
        console.error('Delete modal elements not found');
        return;
    }

    // Close modal when clicking outside
    deleteModal.addEventListener('click', function(event) {
        if (event.target === deleteModal) {
            closeDeleteModal();
        }
    });

    // Close with ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && deleteModal.classList.contains('show')) {
            closeDeleteModal();
        }
    });
}

// === CLOSE DELETE MODAL ===
function closeDeleteModal() {
    const deleteModal = document.getElementById('deleteModal');
    const deleteBtn = document.getElementById('deleteBtn');
    const deleteSpinner = document.getElementById('deleteSpinner');
    const deleteText = deleteBtn ? deleteBtn.querySelector('span:first-child') : null;

    if (deleteModal) deleteModal.classList.remove('show');
    document.body.style.overflow = '';

    // Reset button state
    if (deleteText) deleteText.style.display = 'inline-block';
    if (deleteSpinner) deleteSpinner.style.display = 'none';
    if (deleteBtn) deleteBtn.disabled = false;

    currentUserId = null;
    currentUserName = null;
    currentUserRole = null;
}

// === DELETE USER FUNCTION ===
function deleteUser() {
    if (!currentUserId) {
        showNotification('ID pengguna tidak valid', 'error');
        return;
    }

    const deleteBtn = document.getElementById('deleteBtn');
    const deleteSpinner = document.getElementById('deleteSpinner');
    const deleteText = deleteBtn.querySelector('span:first-child');

    if (!deleteBtn || !deleteSpinner || !deleteText) {
        console.error('Delete button elements not found');
        return;
    }

    // Disable button and show spinner
    deleteText.style.display = 'none';
    deleteSpinner.style.display = 'inline-block';
    deleteBtn.disabled = true;

    // Create form data
    const formData = new FormData();
    formData.append('id', currentUserId);
    formData.append('action', 'delete_user');
    formData.append('csrf_token', CSRF_TOKEN);

    // Send request
    fetch('delete_user.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(text => {
        console.log('Delete response:', text);
        try {
            const data = JSON.parse(text.trim());
            if (data.success) {
                showNotification(data.message, 'success');

                // Reload page after delay
                setTimeout(() => {
                    window.location.reload();
                }, 1500);

            } else {
                showNotification(data.message || 'Gagal menghapus pengguna', 'error');
                closeDeleteModal();
            }
        } catch (e) {
            console.error('JSON parse error:', e);
            showNotification('Terjadi kesalahan saat menghapus', 'error');
            closeDeleteModal();
        }
    })
    .catch(error => {
        console.error('Delete error:', error);
        showNotification('Terjadi kesalahan: ' + error.message, 'error');
        closeDeleteModal();
    });
}

// === SEARCH AND FILTER FUNCTIONS ===
function handleSearch() {
    const searchInput = document.getElementById('searchInput');
    const debounceTimer = setTimeout(() => {
        applyFilters();
    }, 500);

    // Clear previous timer
    if (this.timer) clearTimeout(this.timer);
    this.timer = debounceTimer;
}

function handleFilter() {
    applyFilters();
}

function applyFilters() {
    const search = document.getElementById('searchInput').value;
    const role = document.getElementById('roleFilter').value;
    const kua = document.getElementById('kuaFilter').value;

    let url = 'manajemen_operator.php?';
    const params = new URLSearchParams();

    if (search) params.append('search', search);
    if (role) params.append('role', role);
    if (kua) params.append('kua', kua);

    // Keep page if it's not the first page
    const page = new URLSearchParams(window.location.search).get('page');
    if (page && page > 1) {
        params.append('page', 1); // Always go to first page when filtering
    }

    window.location.href = url + params.toString();
}

// === FORM VALIDATION ===
function initFormValidation() {
    // NIK validation (only numbers, max 16 digits)
    const nikInput = document.getElementById('nik');
    if (nikInput) {
        nikInput.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 16);
        });
    }

    // No HP validation (only numbers, max 13 digits)
    const noHpInput = document.getElementById('no_hp');
    if (noHpInput) {
        noHpInput.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 13);
        });
    }
}

// === USER MODAL FUNCTIONS ===
function initUserModal() {
    const userModal = document.getElementById('userModal');
    const roleSelect = document.getElementById('role');

    if (roleSelect) {
        roleSelect.addEventListener('change', toggleOperatorFields);
    }

    // Close modal when clicking outside
    if (userModal) {
        userModal.addEventListener('click', function(event) {
            if (event.target === userModal) {
                closeUserModal();
            }
        });
    }

    // Close with ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && userModal && userModal.classList.contains('show')) {
            closeUserModal();
        }
    });
}

function toggleOperatorFields() {
    const role = document.getElementById('role').value;
    const kuaGroup = document.getElementById('kuaGroup');
    const operatorTugasGroup = document.getElementById('operatorTugasGroup');

    if (kuaGroup) {
        if (role === 'user') {
            kuaGroup.style.display = 'block';
            if (operatorTugasGroup) operatorTugasGroup.style.display = 'none';
        } else if (role === 'operator') {
            kuaGroup.style.display = 'none';
            if (operatorTugasGroup) operatorTugasGroup.style.display = 'block';
        } else {
            kuaGroup.style.display = 'none';
            if (operatorTugasGroup) operatorTugasGroup.style.display = 'none';
        }
    }
}

function switchTab(tabName) {
    // Update tabs
    document.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
    });

    if (tabName === 'kecamatan') {
        document.querySelector('.tab[onclick="switchTab(\'kecamatan\')"]').classList.add('active');
        document.getElementById('kecamatanTab').classList.add('active');
        document.getElementById('kuaTab').classList.remove('active');
    } else {
        document.querySelector('.tab[onclick="switchTab(\'kua\')"]').classList.add('active');
        document.getElementById('kuaTab').classList.add('active');
        document.getElementById('kecamatanTab').classList.remove('active');
    }
}

function openAddModal() {
    console.log('Opening add modal');
    const modal = document.getElementById('userModal');
    const title = document.getElementById('modalTitle');
    const submitText = document.getElementById('submitText');

    if (!modal || !title || !submitText) {
        console.error('User modal elements not found');
        return;
    }

    title.innerHTML = '<i class="fas fa-user-plus"></i> Tambah Pengguna Baru';
    submitText.textContent = 'Simpan';

    // Reset form
    resetUserForm();

    // Show modal
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

async function openEditModal(id) {
    console.log('openEditModal called with ID:', id);

    const modal = document.getElementById('userModal');
    const title = document.getElementById('modalTitle');
    const submitText = document.getElementById('submitText');

    if (!modal || !title || !submitText) {
        console.error('User modal elements not found');
        return;
    }

    title.innerHTML = '<i class="fas fa-edit"></i> Edit Pengguna';
    submitText.textContent = 'Update';

    // Reset form first
    resetUserForm();

    // Set user ID
    document.getElementById('userId').value = id;

    try {
        console.log('Fetching user data from get_user.php?id=' + id);

        // Load user data
        const response = await fetch(`get_user.php?id=${id}`);
        console.log('Response status:', response.status);

        const text = await response.text();
        console.log('Raw response:', text);

        const data = JSON.parse(text);
        console.log('Parsed data:', data);

        if (data.success) {
            const user = data.user;
            console.log('User data:', user);

            // Fill form fields
            document.getElementById('nama').value = user.nama || '';
            document.getElementById('nik').value = user.nik || '';
            document.getElementById('no_hp').value = user.no_hp || '';
            document.getElementById('email').value = user.email || '';
            document.getElementById('role').value = user.role || 'user';
            document.getElementById('is_active').value = user.is_active || '1';
            document.getElementById('alamat').value = user.alamat || '';
            document.getElementById('id_kua').value = user.id_kua || '';

            // Make NIK read-only for edit
            const nikInput = document.getElementById('nik');
            nikInput.readOnly = true;
            const nikHelp = document.getElementById('nikHelp');
            nikHelp.style.display = 'block';

            // Toggle fields based on role
            toggleOperatorFields();

            // If operator, load kecamatan and KUA data
            if (user.role === 'operator') {
                console.log('Loading operator tugas data');
                console.log('Kecamatan tugas:', data.kecamatan_tugas);
                console.log('KUA tugas:', data.kua_tugas);

                // Clear all checkboxes first
                document.querySelectorAll('.kecamatan-checkbox').forEach(cb => {
                    cb.checked = false;
                });
                document.querySelectorAll('.kua-checkbox').forEach(cb => {
                    cb.checked = false;
                });

                // Check selected kecamatan
                if (data.kecamatan_tugas && data.kecamatan_tugas.length > 0) {
                    data.kecamatan_tugas.forEach(kecId => {
                        const checkbox = document.getElementById(`kec_${kecId}`);
                        if (checkbox) {
                            checkbox.checked = true;
                            console.log('Checked kecamatan:', kecId);
                        } else {
                            console.warn('Checkbox not found for kecamatan:', kecId);
                        }
                    });
                }

                // Check selected KUA
                if (data.kua_tugas && data.kua_tugas.length > 0) {
                    data.kua_tugas.forEach(kuaId => {
                        const checkbox = document.getElementById(`kua_${kuaId}`);
                        if (checkbox) {
                            checkbox.checked = true;
                            console.log('Checked KUA:', kuaId);
                        } else {
                            console.warn('Checkbox not found for KUA:', kuaId);
                        }
                    });
                }
            }

            // Change password hints for edit
            document.getElementById('passwordHint').textContent = '(kosongkan jika tidak diubah)';
            document.getElementById('confirmHint').textContent = '(kosongkan jika tidak diubah)';

        } else {
            console.error('API returned error:', data.message);
            showNotification('Gagal memuat data pengguna: ' + data.message, 'error');
            return;
        }
    } catch (error) {
        console.error('Error loading user data:', error);
        showNotification('Terjadi kesalahan saat memuat data: ' + error.message, 'error');
    }

    // Show modal
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeUserModal() {
    const modal = document.getElementById('userModal');
    if (modal) {
        modal.classList.remove('show');
        document.body.style.overflow = '';
    }
    resetUserForm();
}

function resetUserForm() {
    const form = document.getElementById('userForm');
    if (form) {
        form.reset();
        form.querySelector('#userId').value = '';
    }

    // Uncheck all checkboxes
    document.querySelectorAll('.kecamatan-checkbox').forEach(cb => {
        cb.checked = false;
    });
    document.querySelectorAll('.kua-checkbox').forEach(cb => {
        cb.checked = false;
    });

    // Reset role to user
    const roleSelect = document.getElementById('role');
    if (roleSelect) {
        roleSelect.value = 'user';
        toggleOperatorFields();
    }

    // Reset tabs
    switchTab('kecamatan');

    // Reset NIK help text and readonly
    const nikHelp = document.getElementById('nikHelp');
    if (nikHelp) nikHelp.style.display = 'none';

    const nikInput = document.getElementById('nik');
    if (nikInput) nikInput.readOnly = false;

    // Reset password hints
    document.getElementById('passwordHint').textContent = '*';
    document.getElementById('confirmHint').textContent = '*';
}

function selectAllKecamatan() {
    document.querySelectorAll('.kecamatan-checkbox').forEach(cb => {
        cb.checked = true;
    });
}

function deselectAllKecamatan() {
    document.querySelectorAll('.kecamatan-checkbox').forEach(cb => {
        cb.checked = false;
    });
}

function selectAllKua() {
    document.querySelectorAll('.kua-checkbox').forEach(cb => {
        cb.checked = true;
    });
}

function deselectAllKua() {
    document.querySelectorAll('.kua-checkbox').forEach(cb => {
        cb.checked = false;
    });
}

// === SAVE USER FUNCTION ===
function saveUser() {
    const userId = document.getElementById('userId').value;
    const nama = document.getElementById('nama').value.trim();
    const nik = document.getElementById('nik').value.trim();
    const noHp = document.getElementById('no_hp').value.trim();
    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirm_password').value;
    const role = document.getElementById('role').value;

    // Basic validation
    if (!nama) {
        showNotification('Nama wajib diisi', 'error');
        return;
    }

    if (!/^\d{16}$/.test(nik)) {
        showNotification('NIK harus 16 digit angka', 'error');
        return;
    }

    if (!/^\d{10,13}$/.test(noHp)) {
        showNotification('No HP harus 10-13 digit angka', 'error');
        return;
    }

    // For new user, password is required
    if (!userId && password.length < 6) {
        showNotification('Password minimal 6 karakter untuk user baru', 'error');
        return;
    }

    // For existing user, password is optional but if filled, must be at least 6 chars
    if (userId && password && password.length < 6) {
        showNotification('Password minimal 6 karakter', 'error');
        return;
    }

    // Password confirmation
    if (password && password !== confirmPassword) {
        showNotification('Konfirmasi password tidak cocok', 'error');
        return;
    }

    // HILANGKAN validasi kecamatan/KUA untuk operator
    // Operator boleh tidak memiliki tugas kecamatan atau KUA

    // Show loading
    const submitBtn = document.getElementById('submitBtn');
    const submitText = document.getElementById('submitText');
    const submitSpinner = document.getElementById('submitSpinner');

    submitText.style.display = 'none';
    submitSpinner.style.display = 'inline-block';
    submitBtn.disabled = true;

    // Prepare form data
    const formData = new FormData(document.getElementById('userForm'));
    formData.append('action', userId ? 'update_user' : 'add_user');
    formData.append('csrf_token', CSRF_TOKEN);

    // Send request
    fetch('save_user.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(text => {
        console.log('Save response:', text);
        try {
            const data = JSON.parse(text.trim());
            if (data.success) {
                showNotification(data.message, 'success');
                setTimeout(() => {
                    closeUserModal();
                    window.location.reload();
                }, 1500);
            } else {
                showNotification(data.message || 'Gagal menyimpan', 'error');
                submitText.style.display = 'inline-block';
                submitSpinner.style.display = 'none';
                submitBtn.disabled = false;
            }
        } catch (e) {
            console.error('JSON parse error:', e);
            showNotification('Terjadi kesalahan saat menyimpan', 'error');
            submitText.style.display = 'inline-block';
            submitSpinner.style.display = 'none';
            submitBtn.disabled = false;
        }
    })
    .catch(error => {
        console.error('Save error:', error);
        showNotification('Terjadi kesalahan: ' + error.message, 'error');
        submitText.style.display = 'inline-block';
        submitSpinner.style.display = 'none';
        submitBtn.disabled = false;
    });
}

// === NOTIFICATION FUNCTION ===
function showNotification(message, type = 'success') {
    const notificationArea = document.getElementById('notificationArea');

    if (!notificationArea) {
        console.error('Notification area not found');
        return;
    }

    const notification = document.createElement('div');
    notification.className = `notification ${type}`;
    notification.style.cssText = `
        padding: 15px 20px;
        margin-bottom: 15px;
        border-radius: 8px;
        color: white;
        font-weight: 500;
        display: flex;
        justify-content: space-between;
        align-items: center;
        animation: slideIn 0.3s ease;
        ${type === 'success' ? 'background: #28a745;' : ''}
        ${type === 'error' ? 'background: #dc3545;' : ''}
        ${type === 'warning' ? 'background: #ffc107; color: #333;' : ''}
        ${type === 'info' ? 'background: #17a2b8;' : ''}
    `;

    notification.innerHTML = `
        <div>${message}</div>
        <button class="close-btn" onclick="this.parentElement.remove()" style="
            background: none;
            border: none;
            color: white;
            font-size: 18px;
            cursor: pointer;
            padding: 0;
            margin-left: 15px;
        ">
            <i class="fas fa-times"></i>
        </button>
    `;

    notificationArea.appendChild(notification);

    // Auto remove after 5 seconds
    setTimeout(() => {
        if (notification.parentNode) {
            notification.remove();
        }
    }, 5000);
}

