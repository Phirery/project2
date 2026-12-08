(function () {
    'use strict';

    const DEFAULT_DB_AVATAR_KEY = 'samples/paper.png';
    const SIDEBAR_HTML_CACHE_KEY = 'eden_sidebar_html_admin_v2';
    const ADMIN_PROFILE_CACHE_KEY = 'eden_admin_profile_v1';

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

    function clearAdminCache() {
        try {
            sessionStorage.removeItem(ADMIN_PROFILE_CACHE_KEY);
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

    function applyAdminVisualContext(profile) {
        if (!profile) return;
        const userName = profile.tenDangNhap || 'Admin';
        const avatarFallback = userName.split(' ').slice(-2).map(w => w[0]).join('').toUpperCase() || 'AD';

        ADMIN_INFO = {
            id: profile.id || null,
            tenDangNhap: userName,
            avatar: profile.avatar || '',
            vaiTro: 'quantri'
        };

        ['topUserName', 'sidebarUserName'].forEach(id => {
            const el = document.getElementById(id);
            if (el && el.textContent !== userName) {
                el.textContent = userName;
            }
        });

        renderAdminHeaderAvatars(profile.avatar || '', avatarFallback);

        if (typeof profile.unreadCount === 'number') {
            UNREAD_NOTIFICATION_COUNT = profile.unreadCount;
            applyUnreadBadges(profile.unreadCount);
        }
    }

    async function loadSidebar() {
        const cachedHtml = readSessionCache(SIDEBAR_HTML_CACHE_KEY);
        const cachedProfile = readJsonCache(ADMIN_PROFILE_CACHE_KEY);

        if (cachedHtml) {
            mountSidebarHtml(cachedHtml);
            if (cachedProfile) {
                applyAdminVisualContext(cachedProfile);
            }
            initRevalidation();
            return;
        }

        try {
            const response = await fetch(COMPONENT_PATH + 'sidebar-admin.html');
            const html = await response.text();
            writeSessionCache(SIDEBAR_HTML_CACHE_KEY, html);
            mountSidebarHtml(html);
            if (cachedProfile) {
                applyAdminVisualContext(cachedProfile);
            }
            initRevalidation();
        } catch (error) {
            console.error('Error loading sidebar:', error);
            document.body.classList.add('sidebar-ready');
        }
    }

    function movePageContent() {
        const pageContent = document.getElementById('page-content');
        const contentArea = document.getElementById('adminContentArea');
        if (pageContent && contentArea) {
            while (pageContent.firstChild) {
                contentArea.appendChild(pageContent.firstChild);
            }
            pageContent.remove();
        }
    }

    function loadSidebarCSS() {
        if (document.getElementById('sidebar-admin-css')) return;

        const link = document.createElement('link');
        link.id = 'sidebar-admin-css';
        link.rel = 'stylesheet';
        link.href = 'assets/css/sidebar-admin.css';
        document.head.appendChild(link);
    }

    function initRevalidation() {
        loadAdminInfo();
        loadUnreadNotificationsCount();
        setInterval(loadUnreadNotificationsCount, 30000);
    }

    function hasCustomAvatar(avatarUrl) {
        return typeof avatarUrl === 'string'
            && avatarUrl.trim() !== ''
            && !avatarUrl.includes(DEFAULT_DB_AVATAR_KEY);
    }

    function renderAdminHeaderAvatars(avatarUrl, fallbackText) {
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
                img.alt = 'Avatar quản trị viên';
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

    async function loadAdminInfo() {
        try {
            const response = await fetch(`${API_BASE_ADMIN}/get-admin-info.php`, {
                credentials: 'include'
            });

            const data = await response.json();

            if (data.success) {
                const prev = readJsonCache(ADMIN_PROFILE_CACHE_KEY) || {};
                const profile = {
                    id: data.data.id,
                    tenDangNhap: data.data.tenDangNhap || 'Admin',
                    avatar: data.data.avatar || '',
                    unreadCount: typeof prev.unreadCount === 'number' ? prev.unreadCount : undefined,
                };
                writeSessionCache(ADMIN_PROFILE_CACHE_KEY, JSON.stringify(profile));
                applyAdminVisualContext(profile);
            } else {
                clearAdminCache();
                handleSessionExpired(data.message || null);
            }
        } catch (error) {
            console.error('Error loading admin info:', error);
            clearAdminCache();
            handleSessionExpired('fetch_failed');
        }
    }

    async function loadUnreadNotificationsCount() {
        try {
            const response = await fetch(`${API_BASE_ADMIN}/get-unread-notifications-count.php`, {
                credentials: 'include'
            });
            const data = await response.json();
            const count = data.success ? Number(data.count || 0) : 0;

            UNREAD_NOTIFICATION_COUNT = count;
            applyUnreadBadges(count);

            const prev = readJsonCache(ADMIN_PROFILE_CACHE_KEY);
            if (prev) {
                prev.unreadCount = count;
                writeSessionCache(ADMIN_PROFILE_CACHE_KEY, JSON.stringify(prev));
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
            'dashboard-admin.html': '<i class="fas fa-chart-line me-2"></i>Dashboard',
            'quan-ly-lich-kham.html': '<i class="fas fa-calendar-check me-2"></i>Quản Lý Lịch Khám',
            'quan-ly-lich-bieu.html': '<i class="fas fa-calendar-alt me-2"></i>Quản Lý Lịch Biểu',
            'quan-ly-thuoc.html': '<i class="fas fa-pills me-2"></i>Quản Lý Thuốc',
            'quan-ly-khoa.html': '<i class="fas fa-hospital me-2"></i>Quản Lý Khoa',
            'quan-ly-benh-nhan.html': '<i class="fas fa-user-injured me-2"></i>Quản Lý Bệnh Nhân',
            'quan-ly-bac-si.html': '<i class="fas fa-user-md me-2"></i>Quản Lý Bác Sĩ',
            'quan-ly-nhan-vien.html': '<i class="fas fa-user-nurse me-2"></i>Quản Lý Nhân Viên',
            'quan-ly-tai-khoan.html': '<i class="fas fa-users-cog me-2"></i>Quản Lý Tài Khoản',
            'quan-ly-lien-he.html': '<i class="fas fa-envelope me-2"></i>Quản Lý Liên Hệ',
            'thong-ke.html': '<i class="fas fa-chart-bar me-2"></i>Thống Kê',
            'thong-bao-admin.html': '<i class="fas fa-bell me-2"></i>Thông Báo',
            'tai-khoan-ca-nhan.html': '<i class="fas fa-user-circle me-2"></i>Tài Khoản'
        };

        pageTitle.innerHTML = pageTitles[currentPage] || '<i class="fas fa-chart-line me-2"></i>Dashboard';
    }

    window.handleLogout = async function () {
        clearAdminCache();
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

    if (document.getElementById('sidebar-placeholder')) {
        loadSidebar();
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadSidebar);
    } else {
        loadSidebar();
    }
})();
