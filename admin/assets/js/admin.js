/**
 * Admin Panel — JavaScript
 * Ortak fonksiyonlar, UI etkileşimleri ve anlık bildirimler
 */

const Admin = {
    _lastPollTime: null,
    _pollInterval: null,
    _notificationSound: null,

    /**
     * Sidebar toggle (mobile)
     */
    initSidebar() {
        const hamburger = document.querySelector('.hamburger');
        const sidebar = document.querySelector('.sidebar');
        if (hamburger && sidebar) {
            hamburger.addEventListener('click', () => {
                sidebar.classList.toggle('open');
            });
            // Overlay tıklamayla kapat
            document.addEventListener('click', (e) => {
                if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== hamburger) {
                    sidebar.classList.remove('open');
                }
            });
        }
    },

    /**
     * Multilang tabs
     */
    initLangTabs() {
        document.querySelectorAll('.lang-tabs').forEach(tabGroup => {
            const tabs = tabGroup.querySelectorAll('.lang-tab');
            const groupId = tabGroup.dataset.group;

            tabs.forEach(tab => {
                tab.addEventListener('click', () => {
                    const lang = tab.dataset.lang;
                    // Tab aktifliği
                    tabs.forEach(t => t.classList.remove('active'));
                    tab.classList.add('active');
                    // İçerik göster/gizle
                    document.querySelectorAll(`.lang-content[data-group="${groupId}"]`).forEach(c => {
                        c.classList.toggle('active', c.dataset.lang === lang);
                    });
                });
            });
        });
    },

    /**
     * Image preview on upload
     */
    initImageUpload() {
        document.querySelectorAll('.upload-area input[type="file"]').forEach(input => {
            input.addEventListener('change', (e) => {
                const file = e.target.files[0];
                if (!file) return;

                const area = input.closest('.upload-area');
                const previewId = area.dataset.preview;
                const previewEl = document.getElementById(previewId);

                if (previewEl && file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = (ev) => {
                        previewEl.innerHTML = `
                            <div class="upload-preview">
                                <img src="${ev.target.result}" alt="Önizleme">
                                <button type="button" class="remove-btn" onclick="Admin.removeImage('${previewId}', '${input.id}')" title="Kaldır">×</button>
                            </div>
                        `;
                    };
                    reader.readAsDataURL(file);
                }
            });
        });
    },

    /**
     * Yüklenen görseli kaldır
     */
    removeImage(previewId, inputId) {
        const preview = document.getElementById(previewId);
        const input = document.getElementById(inputId);
        if (preview) preview.innerHTML = '';
        if (input) input.value = '';
    },

    /**
     * Silme onayı
     */
    confirmDelete(form, itemName) {
        if (confirm(`"${itemName}" silinecek. Emin misiniz?`)) {
            form.submit();
        }
    },

    /**
     * Alert mesajı otomatik kapat (5 saniye)
     */
    initAlerts() {
        document.querySelectorAll('.alert').forEach(alert => {
            setTimeout(() => {
                alert.style.transition = 'opacity 0.3s, transform 0.3s';
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                setTimeout(() => alert.remove(), 300);
            }, 5000);
        });
    },

    /**
     * Form submit'te loading göster
     */
    initForms() {
        document.querySelectorAll('form[data-loading]').forEach(form => {
            form.addEventListener('submit', () => {
                const btn = form.querySelector('button[type="submit"]');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<span class="icon material-symbols-outlined" style="animation: spin 1s linear infinite;">sync</span> İşleniyor...';
                }
            });
        });
    },

    /**
     * Modal aç
     */
    openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
    },

    /**
     * Modal kapat
     */
    closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }
    },

    // ══════════════════════════════════════
    // Anlık Sipariş Bildirim Sistemi
    // ══════════════════════════════════════

    /**
     * Bildirim sistemini başlat
     */
    initNotifications() {
        // Login sayfasında çalıştırma
        if (document.body.classList.contains('login-page')) return;
        const bell = document.getElementById('notification-bell');
        if (!bell) return;

        const hasOrdersAccess = !!document.querySelector('.sidebar-nav a[href*="orders.php"]');
        if (!hasOrdersAccess) {
            bell.remove();
            return;
        }

        // Başlangıç zamanı — null olursa ilk poll'da sunucu zamanı alınır
        this._lastPollTime = null;
        this._knownOrderIds = new Set();
        this._pollReady = false;

        // API base URL — layout.php'den data attribute ile gelir
        this._apiBase = document.body.dataset.apiBase || 'api/';
        console.log('[Admin] Notification system init, API base:', this._apiBase);

        // Notification API izni iste
        if ('Notification' in window && Notification.permission === 'default') {
            document.addEventListener('click', function askPerm() {
                Notification.requestPermission().then(p => console.log('[Admin] Notification permission:', p));
                document.removeEventListener('click', askPerm);
            }, { once: true });
        }

        // İlk yükleme — sunucu zamanını al + mevcut siparişleri öğren
        this.pollNewOrders(true).then(() => {
            this._pollReady = true;
            console.log('[Admin] Poll ready, last time:', this._lastPollTime, 'known orders:', this._knownOrderIds.size);
            // Polling başlat (8 saniye arayla)
            this._pollInterval = setInterval(() => this.pollNewOrders(false), 8000);
        });
    },

    /**
     * Yeni siparişleri yokla
     */
    async pollNewOrders(silent = false) {
        try {
            const sinceParam = this._lastPollTime ? `?since=${encodeURIComponent(this._lastPollTime)}` : '';
            const url = `${this._apiBase}new-orders.php${sinceParam}`;

            const resp = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });

            if (!resp.ok) {
                console.warn('[Admin] Poll failed:', resp.status, resp.statusText);
                return;
            }
            const data = await resp.json();
            if (!data.success) {
                console.warn('[Admin] Poll API error:', data);
                return;
            }

            // Badge güncelle
            this.updateNotificationBadge(data.new_count);

            // Sidebar sipariş badge güncelle
            const orderBadge = document.querySelector('a[href*="orders.php"] .badge');
            if (orderBadge) {
                orderBadge.textContent = data.new_count;
                orderBadge.style.display = data.new_count > 0 ? '' : 'none';
            }

            // İlk poll'daysa mevcut order ID'lerini kaydet (bildirim göstermeden)
            if (silent && data.new_orders && data.new_orders.length > 0) {
                data.new_orders.forEach(order => this._knownOrderIds.add(String(order.id)));
            }

            // Sonraki poll'larda yeni sipariş varsa bildirim göster
            if (!silent && data.new_orders && data.new_orders.length > 0) {
                let newFound = false;
                data.new_orders.forEach(order => {
                    const oid = String(order.id);
                    if (!this._knownOrderIds.has(oid)) {
                        this._knownOrderIds.add(oid);
                        this.showOrderNotification(order);
                        newFound = true;
                        console.log('[Admin] 🔔 New order detected:', order.id, order.customer_name);
                    }
                });

                // Sipariş sayfasındaysa tabloyu yenile
                if (newFound && window.location.pathname.includes('orders.php')) {
                    setTimeout(() => location.reload(), 2000);
                }
            }

            // Sunucu zamanını güncelle
            if (data.server_time) {
                this._lastPollTime = data.server_time;
            }
        } catch (e) {
            console.warn('[Admin] Poll error:', e.message);
        }
    },

    /**
     * Bildirim badge güncelle
     */
    updateNotificationBadge(count) {
        const badge = document.getElementById('notification-badge');
        const bell = document.getElementById('notification-bell');
        if (badge) {
            badge.textContent = count;
            badge.style.display = count > 0 ? 'flex' : 'none';
        }
        if (bell && count > 0) {
            bell.classList.add('bell-ring');
            setTimeout(() => bell.classList.remove('bell-ring'), 1000);
        }
    },

    /**
     * Sipariş bildirimi göster
     */
    showOrderNotification(order) {
        // In-app toast
        this.showToast(
            `🛒 Yeni Sipariş #${order.id}`,
            `${order.customer_name} — ${parseFloat(order.total).toLocaleString('tr-TR')} ₺`,
            order.order_code
        );

        // Browser notification
        if ('Notification' in window && Notification.permission === 'granted') {
            const n = new Notification('🛒 Yeni Sipariş!', {
                body: `${order.customer_name}\n${parseFloat(order.total).toLocaleString('tr-TR')} ₺\nKod: ${order.order_code || ''}`,
                icon: '../img/logo.svg',
                badge: '../img/logo.svg',
                tag: `order-${order.id}`,
                requireInteraction: true
            });
            n.onclick = () => {
                window.focus();
                window.location.href = 'pages/orders.php';
                n.close();
            };
        }

        // Ses çal
        this.playNotificationSound();
    },

    /**
     * Toast bildirimi göster
     */
    showToast(title, message, code) {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;max-width:360px;';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.style.cssText = `
            background: var(--bg-card, #1e293b);
            border: 1px solid var(--color-primary, #ec6d13);
            border-radius: 12px;
            padding: 14px 18px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.5);
            transform: translateX(120%);
            opacity: 0;
            transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
            cursor: pointer;
        `;
        toast.innerHTML = `
            <div style="display:flex;align-items:center;gap:10px;">
                <span class="material-symbols-outlined" style="font-size:28px;color:var(--color-primary, #ec6d13);">notifications_active</span>
                <div style="flex:1;min-width:0;">
                    <div style="font-weight:700;font-size:0.88rem;margin-bottom:2px;">${title}</div>
                    <div style="font-size:0.8rem;color:var(--text-secondary, #94a3b8);">${message}</div>
                    ${code ? `<code style="font-size:0.7rem;background:rgba(236,109,19,0.15);padding:1px 6px;border-radius:3px;color:var(--color-primary, #ec6d13);letter-spacing:1px;">${code}</code>` : ''}
                </div>
            </div>
        `;
        toast.onclick = () => {
            window.location.href = window.location.pathname.includes('/pages/') ? 'orders.php' : 'pages/orders.php';
        };

        container.appendChild(toast);
        requestAnimationFrame(() => {
            toast.style.transform = 'translateX(0)';
            toast.style.opacity = '1';
        });

        setTimeout(() => {
            toast.style.transform = 'translateX(120%)';
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 400);
        }, 8000);
    },

    /**
     * Bildirim sesi çal
     */
    playNotificationSound() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.type = 'sine';

            // İki tonlu bip
            osc.frequency.setValueAtTime(880, ctx.currentTime);
            osc.frequency.setValueAtTime(1100, ctx.currentTime + 0.15);
            gain.gain.setValueAtTime(0.3, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.4);

            osc.start(ctx.currentTime);
            osc.stop(ctx.currentTime + 0.4);
        } catch (e) { /* Ses desteklenmiyorsa sessiz kal */ }
    },

    /**
     * Tümünü başlat
     */
    init() {
        this.initSidebar();
        this.initLangTabs();
        this.initImageUpload();
        this.initAlerts();
        this.initForms();
        this.initNotifications();
    }
};

// DOM hazır olduğunda başlat
document.addEventListener('DOMContentLoaded', () => Admin.init());

