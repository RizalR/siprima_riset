// JavaScript untuk Halaman Status Permohonan Pindah Online Petugas Desa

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
    
    // === 3. Filter Functions ===
    const filterStatus = document.getElementById('filterStatus');
    
    if (filterStatus) {
        // Preserve filter when changing pages
        const urlParams = new URLSearchParams(window.location.search);
        const filterValue = urlParams.get('filter');
        if (filterValue) {
            filterStatus.value = filterValue;
        }
        
        function applyFilters() {
            const statusValue = filterStatus.value.toLowerCase();
            const rows = document.querySelectorAll('.permohonan-row');
            
            rows.forEach(row => {
                const status = row.getAttribute('data-status');
                
                if (!statusValue || status === statusValue) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        
        filterStatus.addEventListener('change', applyFilters);
    }
});

// === 4. Show Detail Modal ===
function showDetailModal(data) {
    console.log('Data untuk modal:', data);
    
    // Fill modal with data
    document.getElementById('detail-id').textContent = data.id || '-';
    document.getElementById('detail-tanggal').textContent = data.formatted_date || data.created_at || '-';
    document.getElementById('detail-kecamatan').textContent = data.nama_kecamatan || '-';
    document.getElementById('detail-desa').textContent = data.nama_desa || '-';
    document.getElementById('detail-no-kk').textContent = data.no_kk || '-';
    document.getElementById('detail-kepala-keluarga').textContent = data.nama_kepalaKeluarga || '-';
    
    // Alasan Pindah dengan label yang lebih user-friendly
    const alasanLabels = {
        'kerja': 'Pekerjaan',
        'pendidikan': 'Pendidikan',
        'keluarga': 'Keluarga',
        'rumah': 'Pindah Rumah',
        'kembali': 'Kembali ke Kampung Halaman',
        'lainnya': 'Lainnya'
    };
    const alasanPindah = alasanLabels[data.alasan_pindah] || data.alasan_pindah || '-';
    document.getElementById('detail-alasan-pindah').textContent = alasanPindah;
    
    // Alamat Asal dan Tujuan
    document.getElementById('detail-alamat-asal').textContent = data.alamat_asal || '-';
    document.getElementById('detail-alamat-tujuan').textContent = data.alamat_tujuan || '-';
    
    // Status dengan styling
    const statusElement = document.getElementById('detail-status');
    const status = data.status || 'Pending';
    statusElement.textContent = status;
    statusElement.className = 'detail-value status-badge status-' + status.toLowerCase();
    
    // Anggota Keluarga dalam bentuk tabel
    const anggotaElement = document.getElementById('detail-anggota');
    if (data.anggotaKeluarga && data.anggotaKeluarga !== 'null') {
        try {
            const anggota = JSON.parse(data.anggotaKeluarga);
            if (Array.isArray(anggota) && anggota.length > 0) {
                let html = '<table class="anggota-table">';
                html += '<thead><tr><th>Nama</th><th>NIK</th><th>Hubungan</th></tr></thead><tbody>';
                
                anggota.forEach(anggota => {
                    html += `<tr>
                        <td>${anggota.nama || '-'}</td>
                        <td>${anggota.nik || '-'}</td>
                        <td>${anggota.hubungan || '-'}</td>
                    </tr>`;
                });
                
                html += '</tbody></table>';
                anggotaElement.innerHTML = html;
            } else {
                anggotaElement.textContent = 'Tidak ada data anggota keluarga';
            }
        } catch (e) {
            console.error('Error parsing anggota keluarga JSON:', e);
            anggotaElement.textContent = data.anggotaKeluarga;
        }
    } else {
        anggotaElement.textContent = 'Tidak ada data anggota keluarga';
    }
    
    // Keterangan
    const keteranganContainer = document.getElementById('keterangan-container');
    const keteranganElement = document.getElementById('detail-keterangan');
    if (data.keterangan && data.keterangan.trim() !== '') {
        keteranganElement.textContent = data.keterangan;
        keteranganContainer.style.display = 'block';
    } else {
        keteranganContainer.style.display = 'none';
    }
    
    // Dokumen
    const dokumenElement = document.getElementById('detail-dokumen');
    if (data.dokumen && data.dokumen !== 'null') {
        try {
            const documents = JSON.parse(data.dokumen);
            if (Array.isArray(documents) && documents.length > 0) {
                let html = '';
                documents.forEach(doc => {
                    const typeLabels = {
                        'formulir_pindah': 'Formulir F-1.03 Pindah',
                        'foto_pemohon': 'Foto Pemohon',
                        'kk_ktp': 'KK/KTP',
                        'buku_nikah': 'Buku Nikah',
                        'lainnya': 'Dokumen Lain'
                    };
                    
                    const typeLabel = typeLabels[doc.type] || 'Dokumen';
                    const docName = doc.original_name || 'Dokumen';
                    const docPath = doc.path || '';
                    
                    if (docPath) {
                        html += `
                            <div class="document-item">
                                <span class="doc-type">${typeLabel}:</span>
                                <a href="${docPath}" target="_blank" class="doc-link">${docName}</a>
                            </div>
                        `;
                    } else {
                        html += `
                            <div class="document-item">
                                <span class="doc-type">${typeLabel}:</span>
                                <span class="doc-missing">${docName} (File tidak tersedia)</span>
                            </div>
                        `;
                    }
                });
                dokumenElement.innerHTML = html;
            } else {
                dokumenElement.innerHTML = '<div class="document-item"><span class="doc-missing">Tidak ada dokumen</span></div>';
            }
        } catch (e) {
            console.error('Error parsing dokumen JSON:', e);
            // Jika dokumen bukan JSON, tampilkan sebagai link biasa
            dokumenElement.innerHTML = `
                <div class="document-item">
                    <span class="doc-type">Dokumen:</span>
                    <a href="${data.dokumen}" target="_blank" class="doc-link">Lihat Dokumen</a>
                </div>
            `;
        }
    } else {
        dokumenElement.innerHTML = '<div class="document-item"><span class="doc-missing">Tidak ada dokumen</span></div>';
    }
    
    // Alasan Penolakan
    const alasanContainer = document.getElementById('alasan-container');
    const alasanElement = document.getElementById('detail-alasan');
    const editNoticeContainer = document.getElementById('edit-notice-container');
    
    if (status.toLowerCase() === 'ditolak') {
        if (data.alasan && data.alasan.trim() !== '') {
            alasanElement.textContent = data.alasan;
            alasanContainer.style.display = 'block';
        }
        // Tampilkan tombol edit jika status ditolak
        editNoticeContainer.style.display = 'block';
        
        // Setup edit button
        const editBtn = document.getElementById('btnEditModal');
        if (editBtn) {
            editBtn.onclick = function() {
                window.location.href = 'petugas_desa_edit_pindah_online.php?id=' + data.id;
            };
        }
    } else {
        alasanContainer.style.display = 'none';
        editNoticeContainer.style.display = 'none';
    }
    
    // Show modal
    document.getElementById('detailModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}

// === 5. Close Detail Modal ===
function closeDetailModal() {
    document.getElementById('detailModal').classList.remove('show');
    document.body.style.overflow = '';
}

// Close modal when clicking outside
document.getElementById('detailModal').addEventListener('click', function(event) {
    if (event.target === this) {
        closeDetailModal();
    }
});

// Close modal with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape' && document.getElementById('detailModal').classList.contains('show')) {
        closeDetailModal();
    }
});