// Toggle Sidebar Menu on Mobile
document.addEventListener('DOMContentLoaded', function() {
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
    
    // Logout Modal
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
    
    // Filter Status - PERBAIKAN INI: Hapus parameter dari fungsi
    const filterStatus = document.getElementById('filterStatus');
    if (filterStatus) {
        filterStatus.addEventListener('change', function() {
            filterStatusRows();
        });
    }
    
    // Tombol Edit di modal
    const btnEditModal = document.getElementById('btnEditModal');
    if (btnEditModal) {
        btnEditModal.addEventListener('click', function() {
            const id = document.getElementById('detail-id').textContent;
            if (id && id !== '-') {
                window.location.href = 'petugas_desa_edit_permohonan_akta_kematian.php?id=' + id;
            }
        });
    }
    
    // Inisialisasi filter saat halaman dimuat
    filterStatusRows();
});

// Fungsi untuk filter baris
function filterStatusRows() {
    const filterStatus = document.getElementById('filterStatus');
    if (!filterStatus) return;
    
    const filterValue = filterStatus.value.toLowerCase();
    const rows = document.querySelectorAll('.permohonan-row');
    
    rows.forEach(row => {
        const status = row.getAttribute('data-status');
        if (!filterValue || status === filterValue) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// Show Detail Modal - PERBAIKAN INI: Pastikan data yang dikirim valid
function showDetailModal(data) {
    console.log('Data untuk modal:', data);
    
    // Pastikan data adalah objek valid
    if (!data || typeof data !== 'object') {
        console.error('Data tidak valid untuk modal');
        alert('Data tidak valid. Silakan refresh halaman.');
        return;
    }
    
    try {
        // Fill modal with data dengan fallback yang aman
        document.getElementById('detail-id').textContent = data.id || '-';
        document.getElementById('detail-tanggal').textContent = data.formatted_date || data.created_at || '-';
        document.getElementById('detail-kecamatan').textContent = data.nama_kecamatan || '-';
        document.getElementById('detail-desa').textContent = data.nama_desa || '-';
        document.getElementById('detail-dusun').textContent = data.dusun || '-';
        document.getElementById('detail-nama-meninggal').textContent = data.nama_meninggal || '-';
        document.getElementById('detail-nik-meninggal').textContent = data.nik_meninggal || '-';
        document.getElementById('detail-tempat').textContent = data.tempat || '-';
        document.getElementById('detail-tanggal-kematian').textContent = data.formatted_tanggal_kematian || data.tanggal_kematian || '-';
        document.getElementById('detail-nama-ayah').textContent = data.nama_ayah || '-';
        document.getElementById('detail-nik-ayah').textContent = data.nik_ayah || '-';
        document.getElementById('detail-nama-ibu').textContent = data.nama_ibu || '-';
        document.getElementById('detail-nik-ibu').textContent = data.nik_ibu || '-';
        
        // Status dengan styling
        const statusElement = document.getElementById('detail-status');
        const status = data.status || 'diajukan';
        const statusText = status.charAt(0).toUpperCase() + status.slice(1);
        statusElement.textContent = statusText;
        
        // Hapus semua kelas status sebelumnya
        statusElement.className = 'detail-value status-badge';
        // Tambahkan kelas status yang sesuai
        const statusClass = 'status-' + status.toLowerCase();
        statusElement.classList.add(statusClass);
        
        // Keterangan
        const keteranganContainer = document.getElementById('keterangan-container');
        const keteranganElement = document.getElementById('detail-keterangan');
        if (data.keterangan && data.keterangan.trim() !== '' && data.keterangan !== 'null') {
            keteranganElement.textContent = data.keterangan;
            keteranganContainer.style.display = 'block';
        } else {
            keteranganContainer.style.display = 'none';
        }
        
        // Dokumen
        const dokumenElement = document.getElementById('detail-dokumen');
        dokumenElement.innerHTML = ''; // Clear previous content
        
        if (data.dokumen && data.dokumen !== 'null' && data.dokumen.trim() !== '') {
            try {
                // Coba parse sebagai JSON
                const documents = JSON.parse(data.dokumen);
                
                if (Array.isArray(documents) && documents.length > 0) {
                    let html = '';
                    documents.forEach(doc => {
                        if (!doc) return;
                        
                        const typeLabels = {
                            'surat_kematian': 'Surat Keterangan Kematian',
                            'formulir': 'Formulir F-2.01 Kematian',
                            'kk': 'Kartu Keluarga (KK)',
                            'ktp_meninggal': 'KTP Yang Meninggal',
                            'ktp_ahliwaris': 'KTP Ahli Waris',
                            'saksi': 'Surat Keterangan Saksi',
                            'lainnya': 'Dokumen Lainnya'
                        };
                        
                        const type = doc.type || 'lainnya';
                        const typeLabel = typeLabels[type] || 'Dokumen';
                        const docName = doc.original_name || 'Dokumen';
                        const docPath = doc.path || '';
                        
                        if (docPath) {
                            html += `
                                <div class="document-item">
                                    <span class="doc-type">${escapeHtml(typeLabel)}:</span>
                                    <a href="${escapeHtml(docPath)}" target="_blank" class="doc-link">${escapeHtml(docName)}</a>
                                </div>
                            `;
                        } else {
                            html += `
                                <div class="document-item">
                                    <span class="doc-type">${escapeHtml(typeLabel)}:</span>
                                    <span class="doc-missing">${escapeHtml(docName)} (File tidak tersedia)</span>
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
                // Jika dokumen bukan JSON, tampilkan sebagai string biasa
                if (data.dokumen && data.dokumen.startsWith('uploads/')) {
                    dokumenElement.innerHTML = `
                        <div class="document-item">
                            <span class="doc-type">Dokumen:</span>
                            <a href="${escapeHtml(data.dokumen)}" target="_blank" class="doc-link">Lihat Dokumen</a>
                        </div>
                    `;
                } else {
                    dokumenElement.innerHTML = '<div class="document-item"><span class="doc-missing">Dokumen: ' + escapeHtml(data.dokumen) + '</span></div>';
                }
            }
        } else {
            dokumenElement.innerHTML = '<div class="document-item"><span class="doc-missing">Tidak ada dokumen</span></div>';
        }
        
        // Alasan Penolakan
        const alasanContainer = document.getElementById('alasan-container');
        const alasanElement = document.getElementById('detail-alasan');
        if (status.toLowerCase().includes('ditolak') && data.alasan && data.alasan.trim() !== '' && data.alasan !== 'null') {
            alasanElement.textContent = data.alasan;
            alasanContainer.style.display = 'block';
        } else {
            alasanContainer.style.display = 'none';
        }
        
        // Edit Notice untuk status ditolak
        const editNoticeContainer = document.getElementById('edit-notice-container');
        if (status.toLowerCase() === 'ditolak' && data.id) {
            editNoticeContainer.style.display = 'block';
        } else {
            editNoticeContainer.style.display = 'none';
        }
        
        // Show modal
        const detailModal = document.getElementById('detailModal');
        if (detailModal) {
            detailModal.classList.add('show');
            document.body.style.overflow = 'hidden';
        }
        
    } catch (error) {
        console.error('Error dalam showDetailModal:', error);
        alert('Terjadi kesalahan saat menampilkan detail. Silakan refresh halaman.');
    }
}

// Close Detail Modal
function closeDetailModal() {
    const detailModal = document.getElementById('detailModal');
    if (detailModal) {
        detailModal.classList.remove('show');
        document.body.style.overflow = '';
    }
}

// Close modal when clicking outside - PERBAIKAN INI: Tunggu sampai DOM selesai
document.addEventListener('DOMContentLoaded', function() {
    const detailModal = document.getElementById('detailModal');
    if (detailModal) {
        detailModal.addEventListener('click', function(event) {
            if (event.target === this) {
                closeDetailModal();
            }
        });
    }
    
    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
        const detailModal = document.getElementById('detailModal');
        if (event.key === 'Escape' && detailModal && detailModal.classList.contains('show')) {
            closeDetailModal();
        }
    });
});

// Helper function untuk escape HTML
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// PERBAIKAN UTAMA: Pastikan event listener untuk tombol detail berfungsi
document.addEventListener('DOMContentLoaded', function() {
    // Set timeout untuk memastikan semua elemen sudah dimuat
    setTimeout(function() {
        // Cari semua tombol detail
        const detailButtons = document.querySelectorAll('.btn-detail');
        console.log('Found detail buttons:', detailButtons.length);
        
        detailButtons.forEach((button, index) => {
            // Hapus event listener sebelumnya untuk menghindari duplikasi
            const newButton = button.cloneNode(true);
            button.parentNode.replaceChild(newButton, button);
            
            // Tambahkan event listener baru
            newButton.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                console.log('Detail button clicked:', index);
                
                // Cari baris parent
                const row = this.closest('.permohonan-row');
                if (!row) return;
                
                // Ambil data dari row
                const rowIndex = row.querySelector('td:first-child').textContent;
                const rowData = {
                    id: row.querySelector('.btn-edit') ? row.querySelector('.btn-edit').href.split('id=')[1] : '',
                    nama_meninggal: row.querySelector('td:nth-child(5)').textContent,
                    // Ambil data lain yang tersembunyi di atribut data-*
                    // atau lakukan AJAX call untuk mengambil detail lengkap
                };
                
                // Untuk sementara, tampilkan alert
                console.log('Data dari baris:', rowData);
                
                // Jika ada data-json di row, gunakan itu
                const jsonData = row.getAttribute('data-json');
                if (jsonData) {
                    try {
                        const parsedData = JSON.parse(jsonData);
                        showDetailModal(parsedData);
                    } catch (e) {
                        console.error('Error parsing JSON data:', e);
                        alert('Data tidak dapat ditampilkan. Silakan refresh halaman.');
                    }
                } else {
                    // Fallback: coba ambil dari button attribute
                    const buttonData = this.getAttribute('onclick');
                    if (buttonData) {
                        // Extract data dari onclick attribute
                        const match = buttonData.match(/showDetailModal\((.*)\)/);
                        if (match && match[1]) {
                            try {
                                const data = JSON.parse(match[1].replace(/'/g, '"'));
                                showDetailModal(data);
                            } catch (e) {
                                console.error('Error parsing button data:', e);
                                alert('Data tidak dapat ditampilkan. Silakan refresh halaman.');
                            }
                        }
                    }
                }
            });
            
            // Debug: log jika button tidak memiliki onclick
            if (!newButton.hasAttribute('onclick')) {
                console.warn('Button detail tidak memiliki onclick attribute:', newButton);
            }
        });
    }, 100);
});

// Fungsi tambahan untuk pagination
function goToPage(page) {
    window.location.href = '?page=' + page;
}

// Utility function untuk menghapus toast notifications
if (typeof window._userUtils === 'undefined') {
    window._userUtils = {
        removeToasts: function(delay) {
            setTimeout(() => {
                const toasts = document.querySelectorAll('.toast');
                toasts.forEach(toast => toast.remove());
            }, delay || 5000);
        }
    };
}