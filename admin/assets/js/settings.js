/**
 * Settings page helpers
 */
(function () {
    const hasLegacyPasswordStrength = typeof window.checkPasswordStrength === 'function';
    const hasLegacyRestore = typeof window.confirmRestore === 'function';
    const hasLegacyLangAction = typeof window.langAction === 'function';
    const hasLegacyTabSwitch = typeof window.switchTab === 'function';
    const hasLegacyTimeline = typeof window.addTimelineItem === 'function' || typeof window.updateTimelineCount === 'function';

    function getSettingsConfig() {
        return document.getElementById('settings-page-config');
    }

    function getCsrfToken() {
        return getSettingsConfig()?.dataset.csrfToken || '';
    }

    function getRestoreEndpoint() {
        return getSettingsConfig()?.dataset.restoreEndpoint || '../api/restore.php';
    }

    function renderPasswordStrength(password) {
        const container = document.getElementById('password-strength');
        if (!container) return;
        if (!password) {
            container.innerHTML = '';
            return;
        }

        let score = 0;
        const checks = [];

        if (password.length >= 8) { score++; checks.push('8+ karakter'); } else { checks.push('8+ karakter eksik'); }
        if (/[A-Z]/.test(password)) { score++; checks.push('Buyuk harf'); } else { checks.push('Buyuk harf eksik'); }
        if (/[a-z]/.test(password)) { score++; checks.push('Kucuk harf'); } else { checks.push('Kucuk harf eksik'); }
        if (/[0-9]/.test(password)) { score++; checks.push('Rakam'); } else { checks.push('Rakam eksik'); }
        if (/[^a-zA-Z0-9]/.test(password)) { score++; checks.push('Ozel karakter'); } else { checks.push('Ozel karakter opsiyonel'); }

        const colors = ['#e74c3c', '#e74c3c', '#ffa500', '#f1c40f', '#2ecc71', '#27ae60'];
        const labels = ['Cok Zayif', 'Zayif', 'Orta', 'Iyi', 'Guclu', 'Cok Guclu'];

        container.innerHTML =
            '<div style="display:flex;gap:3px;margin-bottom:4px;">' +
            Array.from({ length: 5 }, (_, i) =>
                '<div style="height:3px;flex:1;border-radius:2px;background:' + (i < score ? colors[score] : 'var(--border)') + ';"></div>'
            ).join('') +
            '</div>' +
            '<small style="color:' + colors[score] + ';font-size:0.75rem;">' + labels[score] + '</small>' +
            '<div style="font-size:0.7rem;color:var(--text-muted);margin-top:4px;">' + checks.join(' · ') + '</div>';
    }

    function initRestore() {
        const restoreInput = document.getElementById('restore-file');
        const dropZone = document.getElementById('restore-drop-zone');
        if (!restoreInput || !dropZone) return;

        restoreInput.addEventListener('change', function () {
            if (this.files.length > 0) {
                showSelectedFile(this.files[0]);
            }
        });

        ['dragenter', 'dragover'].forEach((eventName) => {
            dropZone.addEventListener(eventName, (event) => {
                event.preventDefault();
                dropZone.style.borderColor = 'var(--accent)';
                dropZone.style.background = 'rgba(236, 109, 19, 0.05)';
            });
        });

        ['dragleave', 'drop'].forEach((eventName) => {
            dropZone.addEventListener(eventName, (event) => {
                event.preventDefault();
                dropZone.style.borderColor = '';
                dropZone.style.background = '';
            });
        });

        dropZone.addEventListener('drop', (event) => {
            const file = event.dataTransfer.files[0];
            if (!file) return;

            const ext = file.name.split('.').pop().toLowerCase();
            if (!['db', 'zip'].includes(ext)) {
                alert('Sadece .db veya .zip dosyalari desteklenir.');
                return;
            }

            const transfer = new DataTransfer();
            transfer.items.add(file);
            restoreInput.files = transfer.files;
            showSelectedFile(file);
        });
    }

    function addTimelineItem() {
        const container = document.getElementById('timeline-items');
        const countInput = document.getElementById('timeline_count');
        const template = document.getElementById('timeline-item-template');
        if (!container || !countInput || !template) return;

        const idx = container.querySelectorAll('.timeline-form-item').length;
        const html = template.innerHTML.replaceAll('__INDEX__', String(idx));
        container.insertAdjacentHTML('beforeend', html);
        updateTimelineCount();
    }

    function updateTimelineCount() {
        const items = document.querySelectorAll('.timeline-form-item');
        const countInput = document.getElementById('timeline_count');
        if (!countInput) return;

        countInput.value = items.length;
        items.forEach((item, index) => {
            item.dataset.index = String(index);
            item.querySelectorAll('[name]').forEach((el) => {
                el.name = el.name.replace(/timeline_\d+_/, 'timeline_' + index + '_');
            });
        });
    }

    function showSelectedFile(file) {
        const info = document.getElementById('restore-file-info');
        const name = document.getElementById('restore-file-name');
        const size = document.getElementById('restore-file-size');
        const button = document.getElementById('restore-btn');
        const result = document.getElementById('restore-result');
        if (!info || !name || !size || !button || !result) return;

        info.style.display = '';
        name.textContent = file.name;
        const sizeMB = file.size / (1024 * 1024);
        size.textContent = sizeMB > 1 ? sizeMB.toFixed(1) + ' MB' : (file.size / 1024).toFixed(1) + ' KB';
        button.style.display = '';
        result.style.display = 'none';
    }

    function clearRestoreFile() {
        const restoreInput = document.getElementById('restore-file');
        if (restoreInput) restoreInput.value = '';
        const info = document.getElementById('restore-file-info');
        const button = document.getElementById('restore-btn');
        if (info) info.style.display = 'none';
        if (button) button.style.display = 'none';
    }

    function confirmRestore() {
        const restoreInput = document.getElementById('restore-file');
        const file = restoreInput?.files?.[0];
        if (!file) return;

        const ext = file.name.split('.').pop().toLowerCase();
        const type = ext === 'zip' ? 'tam yedek (DB + gorseller)' : 'veritabani';
        const message =
            'DIKKAT: Bu islem geri alinamaz!\n\n' +
            '"' + file.name + '" dosyasindan ' + type + ' geri yüklenecek.\n' +
            'Mevcut verilerinizin uzerine yazilacak.\n\n' +
            'Islem oncesi mevcut veritabaninin otomatik yedegi alinacaktir.\n\n' +
            'Devam etmek istiyor musunuz?';

        if (!confirm(message)) return;
        if (!confirm('Son onay: Tum mevcut veriler degistirilecek. Emin misiniz?')) return;

        executeRestore(file);
    }

    async function executeRestore(file) {
        const btn = document.getElementById('restore-btn');
        const progress = document.getElementById('restore-progress');
        const result = document.getElementById('restore-result');
        const progressText = document.getElementById('restore-progress-text');
        if (!btn || !progress || !result || !progressText) return;

        btn.style.display = 'none';
        progress.style.display = '';
        result.style.display = 'none';

        const formData = new FormData();
        formData.append('backup_file', file);
        formData.append('csrf_token', getCsrfToken());

        try {
            progressText.textContent = 'Dosya yukleniyor ve dogrulaniyor...';

            const response = await fetch(getRestoreEndpoint(), {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            });

            const data = await response.json();
            progress.style.display = 'none';

            if (data.success) {
                let html =
                    '<div style="padding: 16px; background: rgba(34, 197, 94, 0.08); border: 1px solid rgba(34, 197, 94, 0.3); border-radius: 8px;">' +
                    '<div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">' +
                    '<span class="material-symbols-outlined" style="font-size: 24px; color: var(--success);">check_circle</span>' +
                    '<strong style="font-size: 0.95rem;">Geri yukleme basarili.</strong>' +
                    '</div>' +
                    '<p style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 8px;">' + data.message + '</p>';

                if (data.auto_backup) {
                    html += '<div style="font-size: 0.75rem; color: var(--text-muted);">Otomatik yedek: <code>' + data.auto_backup + '</code></div>';
                }

                if (data.migrations && data.migrations.length > 0) {
                    html += '<div style="margin-top: 8px; font-size: 0.75rem; color: var(--warning);">Uygulanan migrationlar: ' + data.migrations.join(', ') + '</div>';
                }

                html += '<button onclick="location.reload()" class="btn btn-primary btn-sm" style="margin-top: 12px;"><span class="material-symbols-outlined icon">refresh</span> Sayfayi Yenile</button></div>';
                result.innerHTML = html;
            } else {
                result.innerHTML =
                    '<div style="padding: 16px; background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px;">' +
                    '<div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">' +
                    '<span class="material-symbols-outlined" style="font-size: 24px; color: var(--danger);">error</span>' +
                    '<strong>Geri yukleme basarisiz</strong>' +
                    '</div>' +
                    '<p style="font-size: 0.82rem; color: var(--text-secondary);">' + data.error + '</p>' +
                    '</div>';
                btn.style.display = '';
            }

            result.style.display = '';
        } catch (error) {
            progress.style.display = 'none';
            result.style.display = '';
            result.innerHTML =
                '<div style="padding: 16px; background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px;">' +
                '<div style="display: flex; align-items: center; gap: 8px;">' +
                '<span class="material-symbols-outlined" style="font-size: 24px; color: var(--danger);">error</span>' +
                '<strong>Baglanti hatasi: ' + error.message + '</strong>' +
                '</div>' +
                '</div>';
            btn.style.display = '';
        }

        clearRestoreFile();
    }

    function langAction(action, lang) {
        if (!lang) {
            alert('Lutfen bir dil secin.');
            return;
        }

        const message = action === 'add'
            ? 'Bu dili eklemek istediginize emin misiniz?'
            : 'Bu dili kaldirmak istediginize emin misiniz?\n(Mevcut ceviriler silinmez.)';

        if (!confirm(message)) return;

        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML =
            '<input type="hidden" name="csrf_token" value="' + getCsrfToken() + '">' +
            '<input type="hidden" name="action" value="save_languages">' +
            '<input type="hidden" name="lang_action" value="' + action + '">' +
            '<input type="hidden" name="lang_code" value="' + lang + '">';
        document.body.appendChild(form);
        form.submit();
    }

    function switchTab(tabId) {
        document.querySelectorAll('.tab-panel').forEach((panel) => panel.classList.remove('active'));
        document.querySelectorAll('.tab-btn').forEach((button) => button.classList.remove('active'));

        const panel = document.getElementById('tab-' + tabId);
        const button = document.querySelector('[data-tab="' + tabId + '"]');
        if (panel) panel.classList.add('active');
        if (button) button.classList.add('active');

        history.replaceState(null, '', 'settings.php#' + tabId);
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!hasLegacyRestore) {
            initRestore();
        }

        if (!hasLegacyTabSwitch) {
            const hash = location.hash.replace('#', '');
            const tabMap = {
                password: 'account',
                recovery: 'account',
                security: 'security',
                hero: 'hero',
                'data-management': 'data',
                backup: 'data',
                languages: 'languages'
            };
            const tab = tabMap[hash] || hash;
            if (tab && document.getElementById('tab-' + tab)) {
                switchTab(tab);
            }
        }
    });

    if (!hasLegacyPasswordStrength) {
        window.checkPasswordStrength = renderPasswordStrength;
    }
    if (!hasLegacyRestore) {
        window.clearRestoreFile = clearRestoreFile;
        window.confirmRestore = confirmRestore;
    }
    if (!hasLegacyLangAction) {
        window.langAction = langAction;
    }
    if (!hasLegacyTabSwitch) {
        window.switchTab = switchTab;
    }
    if (!hasLegacyTimeline) {
        window.addTimelineItem = addTimelineItem;
        window.updateTimelineCount = updateTimelineCount;
    }
})();
