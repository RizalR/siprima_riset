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
    
    // === 3. Add Hover Effects to Cards ===
    const cards = document.querySelectorAll('.card-link');
    cards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            const icon = this.querySelector('.icon-container');
            const viewDetail = this.querySelector('.view-detail');
            
            if (icon && viewDetail) {
                // Add bounce animation to icon
                icon.style.transform = 'scale(1.1)';
                icon.style.transition = 'transform 0.3s ease';
                
                // Animate the arrow
                viewDetail.style.transform = 'translateX(5px)';
                viewDetail.style.transition = 'transform 0.3s ease';
            }
        });
        
        card.addEventListener('mouseleave', function() {
            const icon = this.querySelector('.icon-container');
            const viewDetail = this.querySelector('.view-detail');
            
            if (icon && viewDetail) {
                // Reset icon
                icon.style.transform = 'scale(1)';
                
                // Reset arrow
                viewDetail.style.transform = 'translateX(0)';
            }
        });
    });
    
    // === 4. Card Click Animation ===
    cards.forEach(card => {
        card.addEventListener('click', function(e) {
            // Add click animation
            this.style.transform = 'scale(0.98)';
            this.style.transition = 'transform 0.2s ease';
            
            // Reset animation after click
            setTimeout(() => {
                this.style.transform = '';
            }, 200);
        });
    });
    
    // === 5. Keyboard Navigation for Cards ===
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Tab' && cards.length > 0) {
            const focusedCard = document.activeElement;
            if (focusedCard.classList.contains('card-link')) {
                focusedCard.style.outline = '2px solid #3498db';
                focusedCard.style.outlineOffset = '2px';
            }
        }
    });
    
    cards.forEach(card => {
        card.addEventListener('blur', function() {
            this.style.outline = '';
        });
    });
    
    // === 6. Page Load Animation ===
    window.addEventListener('load', function() {
        const cards = document.querySelectorAll('.card-link');
        cards.forEach((card, index) => {
            setTimeout(() => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.animation = `fadeInUp 0.5s ease forwards ${index * 0.1}s`;
            }, 100);
        });
    });
});

// CSS Animation Keyframes (dynamically added)
const style = document.createElement('style');
style.textContent = `
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
`;
document.head.appendChild(style);