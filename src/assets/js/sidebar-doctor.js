(function () {
    'use strict';

    const DEFAULT_DB_AVATAR_KEY = 'samples/paper.png';
    const SIDEBAR_HTML_CACHE_KEY = 'eden_sidebar_html_doctor_v1';
    const DOCTOR_PROFILE_CACHE_KEY = 'eden_doctor_profile_v1';

    const doctorHelper = window.DoctorPageHelper || {};
    const COMPONENT_PATH = doctorHelper.componentPath || window.COMPONENT_PATH || 'components/';
    const API_BASE_DOCTOR = doctorHelper.doctorApiBase || window.API_BASE_DOCTOR || '';
    const API_BASE_AUTH = doctorHelper.authApiBase || window.API_BASE_AUTH || '';

    window.DOCTOR_INFO = window.DOCTOR_INFO || {};

    function readSessionCache(key) {
        try {
            return sessionStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function writeSessionCache(key, value) {
        try {
            sessionStorage.setItem(key, value);
        } catch (e) {
            // Ignore storage errors
        }
    }

    function readJsonCache(key) {
        const raw = readSessionCache(key);
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function clearDoctorCache() {
        try {
            sessionStorage.removeItem(DOCTOR_PROFILE_CACHE_KEY);
            sessionStorage.removeItem(SIDEBAR_HTML_CACHE_KEY);
        } catch (e) {
            // Ignore
        }
    }

    function mountSidebarHtml(html) {
        const placeholder = document.getElementById('sidebar-placeholder');
        if (placeholder) {
            placeholder.innerHTML = html;
        }
        movePageContent();
        loadSidebarCSS();
        setupMobileMenu();
        setupScrollEffects();
        setActiveNavLink();
        updatePageTitle();
        document.body.classList.add('sidebar-ready');
    }

    function applyDoctorVisualContext(profile) {
        if (!profile) return;
        const doctorName = profile.tenBacSi || 'Bác sĩ';
        const firstLetters = doctorName.split(' ').slice(-2).map(w => w[0]).join('').toUpperCase() || 'BS';

        window.DOCTOR_INFO = {
            id: profile.id || null,
            tenBacSi: doctorName,
            avatar: profile.avatar || '',
            vaiTro: 'bacsi'
        };

        ['doctorName', 'sidebarDoctorName'].forEach(id => {
            const el = document.getElementById(id);
            if (el && el.textContent !== doctorName) {
                el.textContent = doctorName;
            }
        });

        renderDoctorHeaderAvatars(profile.avatar || '', firstLetters);

        if (typeof profile.unreadCount === 'number') {
            applyUnreadBadges(profile.unreadCount);
        }
    }

    async function loadSidebar() {
        const cachedHtml = readSessionCache(SIDEBAR_HTML_CACHE_KEY);
        const cachedProfile = readJsonCache(DOCTOR_PROFILE_CACHE_KEY);

        if (cachedHtml) {
            mountSidebarHtml(cachedHtml);
            if (cachedProfile) {
                applyDoctorVisualContext(cachedProfile);
            }
            initRevalidation();
            return;
        }

        try {
            const response = await fetch(COMPONENT_PATH + 'sidebar-doctor.html');
            const html = await response.text();
            writeSessionCache(SIDEBAR_HTML_CACHE_KEY, html);
            mountSidebarHtml(html);
            if (cachedProfile) {
                applyDoctorVisualContext(cachedProfile);
            }
            initRevalidation();
        } catch (error) {
            console.error('Error loading sidebar:', error);
            document.body.classList.add('sidebar-ready');
        }
    }

    function movePageContent() {
        const pageContent = document.getElementById('page-content');
        const contentArea = document.getElementById('doctorContentArea');
        if (pageContent && contentArea) {
            while (pageContent.firstChild) {
                contentArea.appendChild(pageContent.firstChild);
            }
            pageContent.remove();
        }
    }

    function loadSidebarCSS() {
        if (document.getElementById('sidebar-doctor-css')) return;

        const link = document.createElement('link');
        link.id = 'sidebar-doctor-css';
        link.rel = 'stylesheet';
        link.href = 'assets/css/sidebar-doctor.css';
        document.head.appendChild(link);
    }

    function initRevalidation() {
        loadDoctorInfo();
        loadUnreadNotificationsCount();
        setInterval(loadUnreadNotificationsCount, 30000);
    }

    function hasCustomAvatar(avatarUrl) {
        return typeof avatarUrl === 'string'
            && avatarUrl.trim() !== ''
            && !avatarUrl.includes(DEFAULT_DB_AVATAR_KEY);
    }

    function renderDoctorHeaderAvatars(avatarUrl, fallbackText) {
        const useImage = hasCustomAvatar(avatarUrl);
        const nextKey = useImage ? `img:${avatarUrl}` : `text:${fallbackText}`;

        document.querySelectorAll('#sidebarUserAvatar, #topUserAvatar').forEach(el => {
            if (!el) return;
            if (el.dataset.avatarKey === nextKey) return;

            el.dataset.avatarKey = nextKey;
            el.innerHTML = '';
            el.style.overflow = 'hidden';

            const fallbackSpan = document.createElement('span');
            fallbackSpan.className = 'user-avatar-fallback';
            fallbackSpan.textContent = fallbackText;
            el.appendChild(fallbackSpan);

            if (useImage) {
                const img = document.createElement('img');
                img.className = 'user-avatar-img';
                img.src = avatarUrl;
                img.alt = 'Avatar bác sĩ';
                img.onerror = () => {
                    img.remove();
                    el.dataset.avatarKey = `text:${fallbackText}`;
                };
                el.appendChild(img);
            }
        });
    }

    function applyUnreadBadges(count) {
        const safeCount = Number(count || 0);
        ['topNotifBadge', 'sidebarNotifBadge'].forEach(id => {
            const badge = document.getElementById(id);
            if (!badge) return;
            if (safeCount > 0) {
                if (badge.textContent !== String(safeCount)) {
                    badge.textContent = String(safeCount);
                }
                if (badge.style.display !== 'inline-block') {
                    badge.style.display = 'inline-block';
                }
            } else if (badge.style.display !== 'none') {
                badge.style.display = 'none';
            }
        });
    }

    async function loadDoctorInfo() {
        try {
            const response = await fetch(`${API_BASE_DOCTOR}/get-doctor-info.php`, {
                credentials: 'include'
            });

            const data = await response.json();

            if (data.success) {
                const prev = readJsonCache(DOCTOR_PROFILE_CACHE_KEY) || {};
                const profile = {
                    id: data.data.maBacSi,
                    tenBacSi: data.data.tenBacSi || 'Bác sĩ',
                    avatar: data.data.avatar || '',
                    unreadCount: typeof prev.unreadCount === 'number' ? prev.unreadCount : undefined,
                };
                writeSessionCache(DOCTOR_PROFILE_CACHE_KEY, JSON.stringify(profile));
                applyDoctorVisualContext(profile);
            } else {
                clearDoctorCache();
                handleSessionExpired(data.message || null);
            }
        } catch (error) {
            console.error('Error loading doctor info:', error);
            clearDoctorCache();
            handleSessionExpired('fetch_failed');
        }
    }

    async function loadUnreadNotificationsCount() {
        try {
            const response = await fetch(`${API_BASE_DOCTOR}/get-unread-notifications-count.php`, {
                credentials: 'include'
            });
            const data = await response.json();
            const count = data.success ? Number(data.count || 0) : 0;

            applyUnreadBadges(count);

            const prev = readJsonCache(DOCTOR_PROFILE_CACHE_KEY);
            if (prev) {
                prev.unreadCount = count;
                writeSessionCache(DOCTOR_PROFILE_CACHE_KEY, JSON.stringify(prev));
            }
        } catch (error) {
            console.error('Error loading notification count:', error);
        }
    }

    function setupMobileMenu() {
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const mobileOverlay = document.getElementById('mobileOverlay');

        if (!menuToggle || !sidebar || !mobileOverlay) return;
        if (menuToggle.dataset.bound === '1') return;
        menuToggle.dataset.bound = '1';

        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
            mobileOverlay.classList.toggle('active');
            document.body.style.overflow = sidebar.classList.contains('active') ? 'hidden' : '';
        });

        mobileOverlay.addEventListener('click', () => {
            closeMobileSidebar();
        });

        const menuLinks = sidebar.querySelectorAll('.sidebar-menu a');
        menuLinks.forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 768) {
                    closeMobileSidebar();
                }
            });
        });
    }

    function closeMobileSidebar() {
        const sidebar = document.getElementById('sidebar');
        const mobileOverlay = document.getElementById('mobileOverlay');

        if (sidebar) sidebar.classList.remove('active');
        if (mobileOverlay) mobileOverlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    function setupScrollEffects() {
        const scrollBtn = document.getElementById('scrollTopBtn');
        if (!scrollBtn || scrollBtn.dataset.bound === '1') return;
        scrollBtn.dataset.bound = '1';

        window.addEventListener('scroll', () => {
            scrollBtn.style.display = window.scrollY > 300 ? 'flex' : 'none';
        });
    }

    function setActiveNavLink() {
        const currentPage = window.location.pathname.split('/').pop();
        const menuLinks = document.querySelectorAll('.sidebar-menu a[data-page]');

        menuLinks.forEach(link => {
            const linkPage = link.getAttribute('data-page');
            if (currentPage.includes(linkPage)) {
                link.classList.add('active');
                link.setAttribute('aria-current', 'page');
            } else {
                link.classList.remove('active');
                link.removeAttribute('aria-current');
            }
        });
    }

    function updatePageTitle() {
        const currentPage = window.location.pathname.split('/').pop();
        const pageTitle = document.getElementById('pageTitle');

        if (!pageTitle) return;

        const pageTitles = {
            'dashboard-doctor.html': '<i class="fas fa-chart-line me-2"></i>Dashboard',
            'lich-kham.html': '<i class="fas fa-calendar-check me-2"></i>Lịch Khám',
            'benh-nhan.html': '<i class="fas fa-user-injured me-2"></i>Bệnh Nhân',
            'ho-so-benh-an.html': '<i class="fas fa-file-medical me-2"></i>Hồ Sơ Bệnh Án',
            'thong-bao-bac-si.html': '<i class="fas fa-bell me-2"></i>Thông Báo',
            'tai-khoan-ca-nhan.html': '<i class="fas fa-user-circle me-2"></i>Tài Khoản'
        };

        pageTitle.innerHTML = pageTitles[currentPage] || '<i class="fas fa-chart-line me-2"></i>Dashboard';
    }

    window.handleLogout = async function () {
        clearDoctorCache();
        try {
            const response = await fetch(`${API_BASE_AUTH}/logout.php`, {
                method: 'POST',
                credentials: 'include'
            });

            const data = await response.json();

            if (data.success) {
                showAlert('success', 'Đăng xuất thành công!');
                setTimeout(() => {
                    window.location.href = 'login.html';
                }, 1000);
            } else {
                showAlert('error', 'Không thể đăng xuất. Vui lòng thử lại.');
            }
        } catch (error) {
            console.error('Logout error:', error);
            showAlert('error', 'Lỗi khi đăng xuất');
        }
    };

    window.handleSessionExpired = function (msg) {
        if (
            !msg ||
            msg === 'fetch_failed' ||
            msg.includes('Phiên đăng nhập') ||
            msg.includes('Không có quyền') ||
            msg.includes('Chưa đăng nhập')
        ) {
            clearDoctorCache();
            showAlert('error', 'Phiên đăng nhập hết hạn. Vui lòng đăng nhập lại.');
            setTimeout(() => { window.location.href = 'login.html'; }, 500);
        }
    };

    function ensureShowAlertStyles() {
        if (document.getElementById('showAlertLoginStyle')) return;

        const style = document.createElement('style');
        style.id = 'showAlertLoginStyle';
        style.textContent = `
            .alert-custom {
                padding: 12px 15px;
                border-radius: 8px;
                margin-bottom: 10px;
                font-size: 0.85rem;
                display: flex;
                align-items: center;
                gap: 10px;
                box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
            }
            .alert-stack-container {
                position: fixed;
                top: 80px;
                right: 20px;
                z-index: 99999;
                width: min(420px, calc(100vw - 24px));
                pointer-events: none;
            }
            .alert-stack-container .alert-custom {
                min-width: 0;
                max-width: 100%;
                pointer-events: auto;
            }
            .alert-custom.alert-success {
                background: #d1fae5;
                color: #065f46;
                border-left: 4px solid #10b981;
            }
            .alert-custom.alert-danger {
                background: #f8d7da;
                color: #721c24;
                border-left: 4px solid #dc3545;
            }
            @keyframes showAlertSlideIn {
                from { transform: translateX(400px); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes showAlertSlideOut {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(400px); opacity: 0; }
            }
        `;
        document.head.appendChild(style);
    }

    function getAlertContainer() {
        let container = document.getElementById('alertStackContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'alertStackContainer';
            container.className = 'alert-stack-container';
            document.body.appendChild(container);
        }
        return container;
    }

    window.showAlert = function (type, message) {
        ensureShowAlertStyles();
        const container = getAlertContainer();

        const alertDiv = document.createElement('div');
        alertDiv.className = `alert-custom alert-${type === 'success' ? 'success' : 'danger'}`;
        alertDiv.style.animation = 'showAlertSlideIn 0.3s';

        const icon = document.createElement('i');
        icon.className = `fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}`;

        const content = document.createElement('span');
        content.textContent = message;

        alertDiv.appendChild(icon);
        alertDiv.appendChild(content);
        container.appendChild(alertDiv);

        setTimeout(() => {
            alertDiv.style.animation = 'showAlertSlideOut 0.3s';
            setTimeout(() => {
                alertDiv.remove();
                if (!container.children.length) container.remove();
            }, 300);
        }, 4000);
    };

    if (document.getElementById('sidebar-placeholder')) {
        loadSidebar();
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadSidebar);
    } else {
        loadSidebar();
    }
})();
