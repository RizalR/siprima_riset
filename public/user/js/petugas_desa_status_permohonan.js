// JavaScript untuk Halaman Status Permohonan Petugas Desa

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
});

// === 3. Filter Functions ===
function applyFilters() {
    const jenis = document.getElementById('filterJenis').value;
    const status = document.getElementById('filterStatus').value;
    
    let url = '?';
    if (jenis) url += `jenis=${jenis}&`;
    if (status) url += `filter=${status}&`;
    
    // Remove trailing & or ?
    url = url.replace(/[&?]$/, '');
    if (url === '?') url = '';
    
    window.location.href = 'petugas_desa_status_permohonan.php' + url;
}

// === 4. Show Detail Modal ===
function showDetail(id, jenis) {
    // Show loading state
    const modalContent = document.getElementById('modalContent');
    if (!modalContent) return;
    
    modalContent.innerHTML = '<div class="text-center py-8">Memuat data...</div>';
    document.getElementById('detailModal').classList.add('show');
    document.body.style.overflow = 'hidden';
    
    // Fetch data via AJAX
    fetch(`get_detail_permohonan_petugas_desa.php?id=${id}&jenis=${jenis}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                modalContent.innerHTML = `<div class="text-red-600 text-center py-8">${data.error}</div>`;
                return;
            }
            
            // Build modal content
            let content = '';
            
            // Determine jenis text
            let jenisText = '';
            switch(jenis) {
                case 'kelahiran': jenisText = 'Akta Kelahiran'; break;
                case 'kematian': jenisText = 'Akta Kematian'; break;
                case 'kk': jenisText = 'Kartu Keluarga'; break;
                case 'pindah': jenisText = 'Pindah Alamat'; break;
                case 'pindah_online': jenisText = 'Pindah Masuk'; break;
                case 'laporan': jenisText = 'Laporan Peristiwa'; break;
                default: jenisText = 'Permohonan';
            }
            
            // Determine status class
            let statusClass = '';
            let statusText = data.status || 'diajukan';
            switch(statusText) {
                case 'diajukan':
                    statusClass = 'status-badge status-diajukan';
                    statusText = 'Diajukan';
                    break;
                case 'diproses':
                    statusClass = 'status-badge status-diproses';
                    statusText = 'Diproses';
                    break;
                case 'selesai':
                    statusClass = 'status-badge status-selesai';
                    statusText = 'Selesai';
                    break;
                case 'ditolak':
                    statusClass = 'status-badge status-ditolak';
                    statusText = 'Ditolak';
                    break;
                default:
                    statusClass = 'status-badge';
            }
            
            // General information
            content += `
                <div class="detail-grid">
                    <div class="detail-item">
                        <div class="detail-label">ID Permohonan</div>
                        <div class="detail-value">${data.id || '-'}</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Jenis</div>
                        <div class="detail-value">${jenisText}</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Status</div>
                        <div class="detail-value">
                            <span class="${statusClass}">${statusText}</span>
                            ${data.alasan && statusText === 'Ditolak' ? 
                              `<div class="text-red-600 text-sm mt-2">
                                <strong>Alasan Penolakan:</strong><br>
                                ${escapeHtml(data.alasan)}
                              </div>` : ''}
                        </div>
                    </div>
                </div>
                
                <div class="detail-grid">
                    <div class="detail-item">
                        <div class="detail-label">Tanggal Diajukan</div>
                        <div class="detail-value">${data.tanggal_diajukan || '-'}</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Tanggal Update</div>
                        <div class="detail-value">${data.tanggal_update || '-'}</div>
                    </div>
                </div>
                
                <div class="detail-grid">
                    <div class="detail-item">
                        <div class="detail-label">Kecamatan</div>
                        <div class="detail-value">${escapeHtml(data.nama_kecamatan || '-')}</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Desa</div>
                        <div class="detail-value">${escapeHtml(data.nama_desa || '-')}</div>
                    </div>
                </div>
            `;
            
            // Jenis-specific content
            if (jenis === 'kelahiran') {
                content += `
                    <div class="section-header">Data Bayi</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Nama Bayi</div>
                            <div class="detail-value">${escapeHtml(data.nama_bayi || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Tempat Lahir</div>
                            <div class="detail-value">${escapeHtml(data.tempat_lahir || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Tanggal Lahir</div>
                            <div class="detail-value">${escapeHtml(data.tanggal_lahir_formatted || '-')}</div>
                        </div>
                    </div>
                    
                    <div class="section-header">Data Orang Tua</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Nama Ayah</div>
                            <div class="detail-value">${escapeHtml(data.nama_ayah || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Nama Ibu</div>
                            <div class="detail-value">${escapeHtml(data.nama_ibu || '-')}</div>
                        </div>
                    </div>
                `;
            } else if (jenis === 'kematian') {
                content += `
                    <div class="section-header">Data yang Meninggal</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Nama yang Meninggal</div>
                            <div class="detail-value">${escapeHtml(data.nama_meninggal || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Tanggal Kematian</div>
                            <div class="detail-value">${escapeHtml(data.tanggal_kematian_formatted || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Tempat Kematian</div>
                            <div class="detail-value">${escapeHtml(data.tempat || '-')}</div>
                        </div>
                    </div>
                `;
            } else if (jenis === 'kk') {
                content += `
                    <div class="section-header">Data Kartu Keluarga</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Nama Kepala Keluarga</div>
                            <div class="detail-value">${escapeHtml(data.nama_kepalaKeluarga || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Dusun</div>
                            <div class="detail-value">${escapeHtml(data.dusun || '-')}</div>
                        </div>
                    </div>
                `;
            } else if (jenis === 'pindah' || jenis === 'pindah_online') {
                content += `
                    <div class="section-header">Data Pindah</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Nama Kepala Keluarga</div>
                            <div class="detail-value">${escapeHtml(data.nama_kepalaKeluarga || data.nama_kepalakeluarga || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Alamat Asal</div>
                            <div class="detail-value">${escapeHtml(data.alamat_asal || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Alamat Tujuan</div>
                            <div class="detail-value">${escapeHtml(data.alamat_tujuan || '-')}</div>
                        </div>
                    </div>
                `;
            } else if (jenis === 'laporan') {
                content += `
                    <div class="section-header">Data Laporan Peristiwa</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Jenis Peristiwa</div>
                            <div class="detail-value">${escapeHtml(getJenisPeristiwaText(data.jenis_peristiwa))}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Nama Subjek</div>
                            <div class="detail-value">${escapeHtml(data.nama_subjek || '-')}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Tanggal Peristiwa</div>
                            <div class="detail-value">${escapeHtml(data.tanggal_lahir_mati_formatted || '-')}</div>
                        </div>
                    </div>
                `;
            }
            
            // Keterangan
            if (data.keterangan) {
                content += `
                    <div class="section-header">Keterangan</div>
                    <div class="detail-item">
                        <div class="detail-value" style="white-space: pre-wrap;">${escapeHtml(data.keterangan)}</div>
                    </div>
                `;
            }
            
            modalContent.innerHTML = content;
        })
        .catch(error => {
            console.error('Error fetching detail:', error);
            modalContent.innerHTML = '<div class="text-red-600 text-center py-8">Terjadi kesalahan saat memuat data</div>';
        });
}

// === 5. Hide Detail Modal ===
function hideDetailModal() {
    const detailModal = document.getElementById('detailModal');
    if (detailModal) {
        detailModal.classList.remove('show');
        document.body.style.overflow = '';
    }
}

// === 6. Process Permohonan ===
function processPermohonan(id, jenis) {
    let processUrl = '';
    switch(jenis) {
        case 'kelahiran':
            processUrl = `petugas_desa_proses_akta_kelahiran.php?id=${id}`;
            break;
        case 'kematian':
            processUrl = `petugas_desa_proses_akta_kematian.php?id=${id}`;
            break;
        case 'kk':
            processUrl = `petugas_desa_proses_kk.php?id=${id}`;
            break;
        case 'pindah':
            processUrl = `petugas_desa_proses_pindah_alamat.php?id=${id}`;
            break;
        case 'pindah_online':
            processUrl = `petugas_desa_proses_pindah_online.php?id=${id}`;
            break;
        default:
            alert('Jenis permohonan tidak dikenali');
            return;
    }
    
    if (processUrl) {
        window.location.href = processUrl;
    }
}

// === 7. Edit Permohonan ===
function editPermohonan(id, jenis) {
    let editUrl = '';
    switch(jenis) {
        case 'kelahiran':
            editUrl = `petugas_desa_edit_akta_kelahiran.php?id=${id}`;
            break;
        case 'kematian':
            editUrl = `petugas_desa_edit_akta_kematian.php?id=${id}`;
            break;
        case 'kk':
            editUrl = `petugas_desa_edit_kk.php?id=${id}`;
            break;
        case 'pindah':
            editUrl = `petugas_desa_edit_pindah_alamat.php?id=${id}`;
            break;
        case 'pindah_online':
            editUrl = `petugas_desa_edit_pindah_online.php?id=${id}`;
            break;
        case 'laporan':
            editUrl = `petugas_desa_lapor_peristiwa.php?detail_id=${id}`;
            break;
        default:
            alert('Jenis permohonan tidak dikenali');
            return;
    }
    
    if (editUrl) {
        window.location.href = editUrl;
    }
}

// === Helper Functions ===
function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function getJenisPeristiwaText(jenis) {
    const jenisMap = {
        'lahir': 'Lahir',
        'mati': 'Mati',
        'rentan_adminduk': 'Rentan Administrasi Kependudukan'
    };
    return jenisMap[jenis] || jenis;
}

// Close detail modal when clicking outside
document.getElementById('detailModal')?.addEventListener('click', function(event) {
    if (event.target === this) {
        hideDetailModal();
    }
});

// Close detail modal with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape' && document.getElementById('detailModal')?.classList.contains('show')) {
        hideDetailModal();
    }
});