/* Script extracted from status_permohonan_kk.php
   Uses window._userUtils.ready when available. Exposes showDetailModal and closeDetailModal on window. */

(function(){
  // Expose detail modal functions globally because markup uses inline onclick
  window.showDetailModal = function(data){
    console.log('Data untuk modal:', data);

    // Fill modal with data
    document.getElementById('detail-id').textContent = data.id || '-';
    document.getElementById('detail-tanggal').textContent = data.formatted_date || data.created_at || '-';
    document.getElementById('detail-kecamatan').textContent = data.nama_kecamatan || '-';
    document.getElementById('detail-desa').textContent = data.nama_desa || '-';
    document.getElementById('detail-kepala-keluarga').textContent = data.nama_kepalaKeluarga || '-';

    // Status with styling
    const statusElement = document.getElementById('detail-status');
    const status = data.status || 'Pending';
    statusElement.textContent = status;
    statusElement.className = 'detail-value status-badge status-' + status.toLowerCase();

    // Anggota Keluarga
    document.getElementById('detail-anggota').textContent = data.anggotaKeluarga || '-';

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
              'ktp': 'KTP',
              'kk_lama': 'KK Lama',
              'formulir': 'Formulir',
              'surat_nikah': 'Surat Nikah',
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

    // Alasan Penolakan & Edit Notice
    const alasanContainer = document.getElementById('alasan-container');
    const alasanElement = document.getElementById('detail-alasan');
    const editNoticeContainer = document.getElementById('edit-notice-container');

    if (status.toLowerCase() === 'ditolak') {
      if (data.alasan && data.alasan.trim() !== '') {
        alasanElement.textContent = data.alasan;
        alasanContainer.style.display = 'block';
      }
      editNoticeContainer.style.display = 'block';

      const editBtn = document.getElementById('btnEditModal');
      if (editBtn) {
        editBtn.onclick = function() {
          window.location.href = 'edit_kk.php?id=' + data.id;
        };
      }
    } else {
      alasanContainer.style.display = 'none';
      editNoticeContainer.style.display = 'none';
    }

    // Show modal
    document.getElementById('detailModal').classList.add('show');
    document.body.style.overflow = 'hidden';
  };

  window.closeDetailModal = function() {
    document.getElementById('detailModal').classList.remove('show');
    document.body.style.overflow = '';
  };

  // Initialization that should run after DOM is ready
  const init = function(){
    // Toggle Sidebar Menu on Mobile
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

    if (logoutModal) {
      logoutModal.addEventListener('click', function(event) {
        if (event.target === logoutModal) {
          hideLogoutModal();
        }
      });
    }

    // Preserve filter when changing pages
    const filterSelect = document.getElementById('filterStatus');
    if (filterSelect) {
      // Set current filter value from URL if exists
      const urlParams = new URLSearchParams(window.location.search);
      const filterValue = urlParams.get('filter');
      if (filterValue) {
        filterSelect.value = filterValue;
      }

      // Update URL when filter changes
      filterSelect.addEventListener('change', function() {
        const currentPage = window._statusPermohonanKKPage?.pageNumber || 1;
        const filterValue = this.value;
        let url = '?page=' + currentPage;
        if (filterValue) {
          url += '&filter=' + filterValue;
        }
        window.location.href = url;
      });
    }

    // Filter Status - client side immediate filter
    const filterInput = document.getElementById('filterStatus');
    if (filterInput) {
      filterInput.addEventListener('change', function() {
        const filterValue = this.value.toLowerCase();
        const rows = document.querySelectorAll('.permohonan-row');
        rows.forEach(row => {
          const status = row.getAttribute('data-status');
          if (!filterValue || status === filterValue) {
            row.style.display = '';
          } else {
            row.style.display = 'none';
          }
        });
      });
    }

    // Detail modal behavior (closing)
    const detailModal = document.getElementById('detailModal');
    if (detailModal) {
      detailModal.addEventListener('click', function(event) {
        if (event.target === detailModal) {
          window.closeDetailModal();
        }
      });
    }

    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape' && document.getElementById('detailModal').classList.contains('show')) {
        window.closeDetailModal();
      }
    });
  };

  if (window._userUtils && typeof window._userUtils.ready === 'function') {
    window._userUtils.ready(init);
  } else {
    // Fallback to DOMContentLoaded
    document.addEventListener('DOMContentLoaded', init);
  }
})();