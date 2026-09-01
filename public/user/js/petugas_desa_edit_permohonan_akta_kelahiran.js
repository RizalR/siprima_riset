// JavaScript untuk Halaman Edit Permohonan Akta Kelahiran - Petugas Desa

document.addEventListener('DOMContentLoaded', function() {
    // === 1. Toggle Sidebar Menu on Mobile ===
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
    
    // === 2. Logout Modal ===
    const logoutBtn = document.getElementById('logoutBtn');
    const logoutBtn2 = document.getElementById('logoutBtn2');
    const logoutModal = document.getElementById('logoutModal');
    const confirmLogout = document.getElementById('confirmLogout');
    const cancelLogout = document.getElementById('cancelLogout');
    
    function showLogoutModal() {
        logoutModal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    
    function hideLogoutModal() {
        logoutModal.classList.remove('show');
        document.body.style.overflow = '';
    }
    
    if (logoutBtn) {
        logoutBtn.addEventListener('click', showLogoutModal);
    }
    
    if (logoutBtn2) {
        logoutBtn2.addEventListener('click', showLogoutModal);
    }
    
    if (confirmLogout) {
        confirmLogout.addEventListener('click', function() {
            window.location.href = '../logout.php';
        });
    }
    
    if (cancelLogout) {
        cancelLogout.addEventListener('click', hideLogoutModal);
    }
    
    // Close modal when clicking outside
    if (logoutModal) {
        logoutModal.addEventListener('click', function(event) {
            if (event.target === logoutModal) {
                hideLogoutModal();
            }
        });
    }
    
    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && logoutModal.classList.contains('show')) {
            hideLogoutModal();
        }
    });
    
    // === 3. Preview Surat Keterangan Lahir upload ===
    const aktaInput = document.getElementById('dokumen_akta_kelahiran');
    const aktaPreview = document.getElementById('akta-preview');
    
    if (aktaInput && aktaPreview) {
        aktaInput.addEventListener('change', function() {
            if (this.files.length > 0) {
                const file = this.files[0];
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    if (file.type.startsWith('image/')) {
                        aktaPreview.innerHTML = `
                            <div class="document-item">
                                <div class="doc-info">
                                    <span class="doc-type-badge badge-akta_kelahiran">Surat Keterangan Lahir (Baru)</span>
                                    <span class="doc-name">${file.name}</span>
                                </div>
                                <div class="doc-actions">
                                    <button type="button" class="btn-preview" onclick="previewImage('${e.target.result}')">
                                        <i class="fas fa-eye"></i> Preview
                                    </button>
                                </div>
                            </div>
                        `;
                    } else {
                        aktaPreview.innerHTML = `
                            <div class="document-item">
                                <div class="doc-info">
                                    <span class="doc-type-badge badge-akta_kelahiran">Surat Keterangan Lahir (Baru)</span>
                                    <span class="doc-name">${file.name}</span>
                                </div>
                            </div>
                        `;
                    }
                };
                
                reader.readAsDataURL(file);
            }
        });
    }
    
    // === 4. Form Validation ===
    const editAktaForm = document.getElementById('editAktaForm');
    if (editAktaForm) {
        editAktaForm.addEventListener('submit', function(e) {
            let isValid = true;
            
            // Clear previous error states
            this.querySelectorAll('.form-control').forEach(input => {
                input.classList.remove('is-invalid');
            });
            
            // Validate required fields
            const requiredFields = this.querySelectorAll('[required]');
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('is-invalid');
                    isValid = false;
                }
            });
            
            // Validate jenis kelamin is selected
            const jenisKelaminSelected = this.querySelector('input[name="jenis_kelamin"]:checked');
            if (!jenisKelaminSelected) {
                const radioGroup = this.querySelector('.radio-group');
                if (radioGroup) {
                    radioGroup.style.border = '1px solid #dc2626';
                    radioGroup.style.padding = '5px';
                    radioGroup.style.borderRadius = '6px';
                }
                isValid = false;
            }
            
            // Validate Surat Keterangan Lahir is uploaded
            const aktaInput = document.getElementById('dokumen_akta_kelahiran');
            const existingAkta = aktaPreview.querySelector('.document-item') ? true : false;
            
            if (!aktaInput.files.length && !existingAkta) {
                alert('Dokumen Surat Keterangan Lahir wajib diunggah!');
                isValid = false;
            }
            
            // Validate file sizes for new uploads
            const fileInputs = this.querySelectorAll('input[type="file"]');
            for (let input of fileInputs) {
                if (input.files.length > 0) {
                    const file = input.files[0];
                    if (file.size > 2 * 1024 * 1024) {
                        alert(`File ${file.name} terlalu besar (maksimal 2MB)`);
                        isValid = false;
                        break;
                    }
                }
            }
            
            if (!isValid) {
                e.preventDefault();
                alert('Harap lengkapi semua bidang yang wajib diisi dan periksa file yang diunggah!');
            }
        });
    }
    
    // === 5. Initialize dropdown jika ada data kecamatan ===
    const kecamatanSelect = document.querySelector('select[name="id_kecamatan"]');
    if (kecamatanSelect && kecamatanSelect.value) {
        setTimeout(() => {
            getDesaByKecamatan(kecamatanSelect.value);
        }, 100);
    }
});

// === 6. Dokumen Tambahan Functions ===
let dokumenCounter = 0;

function addDokumenTambahan() {
    const container = document.getElementById('dokumen-tambahan-list');
    if (!container) return;
    
    const newItem = document.createElement('div');
    newItem.className = 'dokumen-tambahan-item';
    newItem.innerHTML = `
        <div class="dokumen-tambahan-header">
            <h4>Dokumen Tambahan #${dokumenCounter + 1}</h4>
            <button type="button" class="btn-remove-dokumen" onclick="removeDokumenTambahan(this)">
                <i class="fas fa-times"></i> Hapus
            </button>
        </div>
        <select name="dokumen_type[]" class="dokumen-type-select" required>
            <option value="">Pilih Jenis Dokumen</option>
            <option value="kk">Kartu Keluarga (KK)</option>
            <option value="ktp_ortu">KTP Orang Tua</option>
            <option value="buku_nikah">Buku Nikah</option>
            <option value="lainnya">Dokumen Lainnya</option>
        </select>
        <div class="file-upload">
            <label class="file-upload-label">
                <i class="fas fa-upload"></i> Unggah File
                <input type="file" name="dokumen_tambahan[]" accept=".jpg,.jpeg,.png" required>
            </label>
            <div class="file-preview">
                <span class="file-name">Belum ada file dipilih</span>
            </div>
        </div>
    `;
    
    container.appendChild(newItem);
    dokumenCounter++;
    
    // Add file change event to the new input
    const fileInput = newItem.querySelector('input[type="file"]');
    const filePreview = newItem.querySelector('.file-preview');
    
    fileInput.addEventListener('change', function() {
        if (this.files.length > 0) {
            const file = this.files[0];
            const fileSizeMB = (file.size / 1024 / 1024).toFixed(2);
            
            if (file.size > 2 * 1024 * 1024) {
                alert(`File ${file.name} terlalu besar (${fileSizeMB} MB). Maksimal 2MB.`);
                this.value = '';
                filePreview.innerHTML = '<span class="file-name">Belum ada file dipilih</span>';
                return;
            }
            
            filePreview.innerHTML = `
                <span class="file-name">${file.name}</span><br>
                <small>Ukuran: ${fileSizeMB} MB</small>
            `;
        } else {
            filePreview.innerHTML = '<span class="file-name">Belum ada file dipilih</span>';
        }
    });
}

function removeDokumenTambahan(button) {
    const item = button.closest('.dokumen-tambahan-item');
    if (item) {
        item.remove();
        dokumenCounter--;
    }
}

function removeExistingDocument(button, index) {
    if (confirm('Apakah Anda yakin ingin menghapus dokumen ini?')) {
        const checkbox = button.closest('.document-item').querySelector('input[type="checkbox"]');
        if (checkbox) {
            checkbox.checked = false;
        }
        button.closest('.document-item').style.display = 'none';
    }
}

// === 7. Get Desa by Kecamatan ===
async function getDesaByKecamatan(kecamatanId) {
    console.log('getDesaByKecamatan called with:', kecamatanId);
    
    const desaSelect = document.getElementById('desa-select');
    if (!desaSelect) {
        console.error('ERROR: Element #desa-select not found!');
        return;
    }
    
    if (!kecamatanId || kecamatanId === '') {
        desaSelect.innerHTML = '<option value="">Pilih Kecamatan terlebih dahulu</option>';
        return;
    }
    
    // Show loading state
    desaSelect.innerHTML = '<option value="">Memuat data desa...</option>';
    desaSelect.disabled = true;
    
    try {
        // Untuk petugas desa, hanya ambil desa yang sesuai dengan wilayahnya
        const response = await fetch(`get_desa.php?kecamatan_id=${kecamatanId}&petugas_desa=true`);
        
        if (response.ok) {
            const data = await response.text();
            console.log('Response:', data.substring(0, 100));
            
            if (data && !data.includes('Error') && !data.includes('Tidak ada')) {
                desaSelect.innerHTML = '<option value="">Pilih Desa</option>' + data;
                desaSelect.disabled = false;
            } else {
                throw new Error('Data desa tidak ditemukan');
            }
        } else {
            throw new Error('Network response was not ok');
        }
        
    } catch (error) {
        console.error('Error:', error);
        
        // Fallback message
        desaSelect.innerHTML = '<option value="">Error: ' + error.message + '</option>';
        desaSelect.disabled = false;
    }
}

// === 8. Preview Functions ===
function previewDocument(path) {
    const extension = path.split('.').pop().toLowerCase();
    
    if (['jpg', 'jpeg', 'png', 'gif'].includes(extension)) {
        previewImage(path);
    } else {
        alert('Format file tidak didukung untuk preview.');
    }
}

function previewImage(src) {
    const modal = document.getElementById('previewModal');
    const content = document.getElementById('previewContent');
    
    if (!modal || !content) return;
    
    content.innerHTML = `<img src="${src}" style="max-width: 100%; max-height: 70vh; display: block; margin: 0 auto;">`;
    modal.style.display = 'flex';
}

function closePreview() {
    const modal = document.getElementById('previewModal');
    const content = document.getElementById('previewContent');
    
    if (modal) modal.style.display = 'none';
    if (content) content.innerHTML = '';
}

// Close preview modal when clicking outside
document.getElementById('previewModal')?.addEventListener('click', function(event) {
    if (event.target === this) {
        closePreview();
    }
});

// Close preview modal with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        const previewModal = document.getElementById('previewModal');
        if (previewModal && previewModal.style.display === 'flex') {
            closePreview();
        }
        
        const logoutModal = document.getElementById('logoutModal');
        if (logoutModal && logoutModal.classList.contains('show')) {
            logoutModal.classList.remove('show');
            document.body.style.overflow = '';
        }
    }
});