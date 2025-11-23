// ==UserScript==
// @name         ANTAM v10 ENHANCED - MS Precision + Auto-Retry
// @namespace    http://tampermonkey.net/
// @version      10.0-enhanced
// @description  Auto-click MS precision + Auto-retry submit!
// @match        https://antrean.logammulia.com/antrian*
// @match        https://antrean.logammulia.com/antrean*
// @grant        none
// @run-at       document-idle
// ==/UserScript==

(function() {
    'use strict';

    const CONFIG = {
        site: "6",
        targetDay: 20,
        targetMonth: 11,
        targetYear: 2025,
        targetHour: 12,
        targetMinute: 0,
        targetSecond: 0,
        targetMillisecond: 600,
        msWindow: 35,

        // ✨ NEW: Auto-Click dengan MS Precision!
        autoClickTime: {
            h: 11,
            m: 59,
            s: 20,
            ms: 500,        // ← Klik di millisecond 500
            msWindow: 100   // ← Window 500-600ms
        },

        // ✨ NEW: Auto-Retry Configuration!
        autoRetry: {
            enabled: true,          // ← Enable auto-retry
            maxAttempts: 5,         // ← Retry maksimal 5x
            intervalMs: 50,         // ← Interval 50ms antar retry
            stopOnSuccess: true     // ← Stop jika berhasil
        },

        allowManualSubmitAfterTarget: true
    };

    console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:16px');
    console.log('%c[ANTAM v10 ENHANCED] 🚀 SCRIPT STARTED!', 'color:#00ff00;font-weight:700;font-size:16px');
    console.log('%c✨ NEW: MS Click + Auto-Retry Enabled!', 'color:#ffff00;font-weight:700;font-size:14px');
    console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:16px');

    setTimeout(() => { initScript(); }, 2000);

    let autoSubmitDone = false, successDetected = false, dropdownPicked = false, buttonClicked = false;
    let retryCount = 0;
    const targetDate = new Date(
        CONFIG.targetYear, CONFIG.targetMonth - 1, CONFIG.targetDay,
        CONFIG.targetHour, CONFIG.targetMinute, CONFIG.targetSecond, CONFIG.targetMillisecond
    );

    function initScript() {
        try {
            Object.defineProperty(document, 'hidden', { get: () => false, configurable: true });
            Object.defineProperty(document, 'visibilityState', { get: () => 'visible', configurable: true });
        } catch (e) {}

        setInterval(() => { try { document.dispatchEvent(new MouseEvent('mousemove', {bubbles:true})); } catch (e) {} }, 10000);

        // ===== AUTO-CLICK "TAMPILKAN BUTIK" dengan MS PRECISION =====
        setInterval(() => {
            if (successDetected || buttonClicked) return;
            const path = window.location.pathname;
            if ((path === '/antrian' || path === '/antrean') && !window.location.search.includes('site=')) {
                const d = new Date();
                const h = d.getHours(), m = d.getMinutes(), s = d.getSeconds(), ms = d.getMilliseconds();

                // ✨ NEW: Check dengan MS Precision!
                const isClickTime =
                    h === CONFIG.autoClickTime.h &&
                    m === CONFIG.autoClickTime.m &&
                    s === CONFIG.autoClickTime.s &&
                    ms >= CONFIG.autoClickTime.ms &&
                    ms < CONFIG.autoClickTime.ms + CONFIG.autoClickTime.msWindow;

                if (isClickTime) {
                    const siteDropdown = document.querySelector('select[name="site"]') || document.getElementById('site');
                    if (siteDropdown && siteDropdown.value === CONFIG.site) {
                        const submitBtn = document.querySelector('button.btn-primary.btn-lg') ||
                                          document.querySelector('button.btn-primary') ||
                                          document.querySelector('form button[type="submit"]');

                        if (submitBtn) {
                            buttonClicked = true;
                            console.log('%c═══════════════════════════════════════', 'color:#ff9800;font-weight:700;font-size:16px');
                            console.log(`%c[ANTAM] 🔄 AUTO-CLICK! ${h}:${m}:${s}.${String(ms).padStart(3,'0')}`, 'color:#ff9800;font-weight:700;font-size:18px');
                            console.log('%c═══════════════════════════════════════', 'color:#ff9800;font-weight:700;font-size:16px');
                            submitBtn.click();
                            updateBanner('clicking');
                        }
                    }
                }
            }
        }, 5);  // ← Check setiap 5ms untuk presisi!

        // ===== AUTO-PICK DROPDOWN =====
        setInterval(() => {
            if (!dropdownPicked && !successDetected && window.location.search.includes('site=')) {
                dropdownPicked = autoPickDropdown();
            }
        }, 2000);

        // ===== DETECT SUCCESS =====
        setInterval(() => { detectSuccess(); }, 500);

        // ===== AUTO-SUBMIT with Millisecond Precision + AUTO-RETRY =====
        setInterval(() => {
            if (successDetected) return;
            if (!window.location.search.includes('site=')) return;
            if (!isSameDay()) { updateBanner('stopped'); return; }

            const now = new Date();
            const h = now.getHours(), m = now.getMinutes(), s = now.getSeconds(), ms = now.getMilliseconds();
            const isExactTarget =
                h === CONFIG.targetHour &&
                m === CONFIG.targetMinute &&
                s === CONFIG.targetSecond &&
                ms >= CONFIG.targetMillisecond &&
                ms < CONFIG.targetMillisecond + CONFIG.msWindow;

            if (isExactTarget && dropdownPicked && isCaptchaSolved()) {
                if (!autoSubmitDone) {
                    autoSubmitDone = true;
                    retryCount = 0;
                    performSubmit(h, m, s, ms);
                }
            }
        }, 5);

        // ✨ NEW: AUTO-RETRY Loop!
        if (CONFIG.autoRetry.enabled) {
            setInterval(() => {
                if (successDetected) return;
                if (!autoSubmitDone) return;
                if (retryCount >= CONFIG.autoRetry.maxAttempts) return;
                if (!window.location.search.includes('site=')) return;
                if (!dropdownPicked || !isCaptchaSolved()) return;

                // Retry submit!
                retryCount++;
                const now = new Date();
                console.log(`%c[ANTAM] 🔁 AUTO-RETRY #${retryCount}/${CONFIG.autoRetry.maxAttempts}`, 'color:#ffff00;font-weight:700;font-size:16px');
                performSubmit(now.getHours(), now.getMinutes(), now.getSeconds(), now.getMilliseconds());

                updateBanner('retry');

            }, CONFIG.autoRetry.intervalMs);
        }

        // ===== ENABLE MANUAL SUBMIT SETELAH JAM TARGET =====
        setInterval(() => {
            if (successDetected) return;
            if (!window.location.search.includes('site=')) return;
            if (!isSameDay()) { updateBanner('stopped'); return; }

            if (CONFIG.allowManualSubmitAfterTarget && isPastTargetTime()) {
                const btn = document.querySelector('button.btn-warning') ||
                            document.querySelector('form[action*="ambil"] button[type="submit"]');
                if (btn) {
                    btn.disabled = false;
                    btn.style.pointerEvents = 'auto';
                    btn.style.opacity = '1';
                }
            }
        }, 1000);

        // ===== CREATE BANNER =====
        createBanner();
        updateBanner();

        setInterval(() => {
            if (!isSameDay()) updateBanner('stopped');
            else if (successDetected) updateBanner('success');
            else if (autoSubmitDone && retryCount >= CONFIG.autoRetry.maxAttempts && !successDetected) updateBanner('manual-refresh');
            else updateBanner();
        }, 1000);

        console.log(`%c[ANTAM v10] ✅ READY!`, 'color:#0f0;font-weight:700;font-size:16px');
        console.log(`%cⓘ Click Target: ${String(CONFIG.autoClickTime.h).padStart(2,'0')}:${String(CONFIG.autoClickTime.m).padStart(2,'0')}:${String(CONFIG.autoClickTime.s).padStart(2,'0')}.${String(CONFIG.autoClickTime.ms).padStart(3,'0')} (±${CONFIG.autoClickTime.msWindow}ms)`, 'color:#00bfff;font-size:14px');
        console.log(`%cⓘ Submit Target: ${String(CONFIG.targetHour).padStart(2,'0')}:${String(CONFIG.targetMinute).padStart(2,'0')}:${String(CONFIG.targetSecond).padStart(2,'0')}.${String(CONFIG.targetMillisecond).padStart(3,'0')} (±${CONFIG.msWindow}ms)`, 'color:#00bfff;font-size:14px');
        console.log(`%cⓘ Auto-Retry: ${CONFIG.autoRetry.enabled ? `ENABLED (${CONFIG.autoRetry.maxAttempts}x @ ${CONFIG.autoRetry.intervalMs}ms)` : 'DISABLED'}`, 'color:#00bfff;font-size:14px');
        console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:16px');
    }

    // ✨ NEW: Fungsi Submit (dipanggil berkali-kali untuk retry)
    function performSubmit(h, m, s, ms) {
        const btn = document.querySelector('button.btn-warning') ||
                    document.querySelector('form[action*="ambil"] button[type="submit"]');
        if (btn) {
            console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:16px');
            console.log(`%c[ANTAM] 🚀 SUBMIT! ${h}:${m}:${s}.${String(ms).padStart(3,'0')}`, 'color:#00ff00;font-weight:700;font-size:20px');
            if (retryCount > 0) {
                console.log(`%c       Attempt #${retryCount + 1}/${CONFIG.autoRetry.maxAttempts + 1}`, 'color:#ffff00;font-weight:700;font-size:14px');
            }
            console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:16px');

            btn.click();
            updateBanner('submit');

            // Check success setelah delay
            setTimeout(() => {
                if (!detectSuccess() && retryCount === 0) {
                    console.log('%c[ANTAM] ⚙️ Starting auto-retry...', 'color:#ffff00;font-weight:700;font-size:14px');
                }
            }, 1000);
        }
    }

    function autoPickDropdown() {
        const dropdown = document.querySelector('select[name="wakda"]') || document.getElementById('wakda');
        if (!dropdown) return false;
        const opts = Array.from(dropdown.querySelectorAll('option'));
        for (let opt of opts) {
            const text = opt.textContent.toLowerCase();
            const isPenuh = /penuh|❌|tutup|full|closed/.test(text);
            if (!opt.disabled && opt.value && opt.value !== '' && !isPenuh) {
                dropdown.value = opt.value;
                opt.selected = true;
                dropdown.dispatchEvent(new Event('change', {bubbles:true}));
                dropdown.dispatchEvent(new Event('input', {bubbles:true}));
                console.log('%c[ANTAM] ✅ Auto-picked: ' + opt.textContent.trim(), 'color:#0f0;font-weight:700;font-size:14px');
                return true;
            }
        }
        return false;
    }

    function isCaptchaSolved() {
        if (typeof grecaptcha !== 'undefined' && grecaptcha.getResponse) {
            const response = grecaptcha.getResponse();
            if (response && response.length > 0) return true;
        }
        const token = document.querySelector('[name="g-recaptcha-response"]');
        return token && token.value && token.value.length > 0;
    }

    function detectSuccess() {
        if (window.location.pathname.includes('/ambil')) {
            successDetected = true;
            updateBanner('success');
            console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:20px');
            console.log('%c[ANTAM] 🎉 SUCCESS! ANTRIAN DIDAPAT!', 'color:#00ff00;font-weight:700;font-size:20px');
            if (retryCount > 0) {
                console.log(`%c       Berhasil di attempt #${retryCount + 1}!`, 'color:#ffff00;font-weight:700;font-size:16px');
            }
            console.log('%c═══════════════════════════════════════', 'color:#00ff00;font-weight:700;font-size:20px');
            return true;
        }
        return false;
    }

    function isSameDay() {
        const now = new Date();
        return now.getDate() === targetDate.getDate() &&
               now.getMonth() === targetDate.getMonth() &&
               now.getFullYear() === targetDate.getFullYear();
    }

    function isPastTargetTime() {
        const now = new Date();
        return now >= targetDate && isSameDay();
    }

    let banner;
    function createBanner() {
        banner = document.createElement('div');
        banner.id = 'antam-v10-banner';
        banner.style.cssText = `
            position: fixed !important;
            bottom: 10px !important;
            right: 10px !important;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
            color: #fff !important;
            padding: 14px 26px !important;
            border-radius: 12px !important;
            font-size: 15px !important;
            font-family: monospace !important;
            z-index: 2147483647 !important;
            font-weight: bold !important;
            box-shadow: 0 3px 12px rgba(0,0,0,0.5) !important;
            line-height: 1.6 !important;
            min-width: 220px !important;
            text-align: center !important;
            transition: background 0.3s !important;
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
        `;

        const appendBanner = () => {
            if (document.body) {
                document.body.appendChild(banner);
                console.log('%c[ANTAM] ✅ Banner created!', 'color:#0f0;font-weight:700');
                return true;
            }
            return false;
        };

        if (!appendBanner()) {
            setTimeout(appendBanner, 500);
        }
    }

    function updateBanner(mode) {
        const now = new Date();
        const diff = targetDate - now;
        const secs = Math.floor(diff / 1000);
        const mins = Math.floor(secs / 60);
        const displaySecs = secs % 60;
        const displayMins = mins % 60;
        const ms = now.getMilliseconds();

        const captchaOk = isCaptchaSolved() ? '✅' : '⏳';
        const slotOk = dropdownPicked ? '✅' : '⏳';
        const siteDropdown = document.querySelector('select[name="site"]');
        const siteSelected = (siteDropdown && siteDropdown.value === CONFIG.site) ? '✅' : '⏳';

        let status = '';
        let bgColor = 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)';
        let textColor = '#fff';

        if (mode === 'success') {
            status = `<strong>[🟢 SUCCESS!]</strong><br>Antrian didapat!`;
            if (retryCount > 0) {
                status += `<br><small>Attempt #${retryCount + 1}</small>`;
            }
            bgColor = 'linear-gradient(135deg, #00ff00 0%, #00cc00 100%)';
            textColor = '#000';
        } else if (mode === 'clicking') {
            status = `<strong>[🔄 CLICKING]</strong><br>Tampilkan Butik...`;
            bgColor = 'linear-gradient(135deg, #ff9800 0%, #ff5722 100%)';
        } else if (mode === 'submit') {
            status = `<strong>[🟡 SUBMIT]</strong><br>Menunggu...`;
            bgColor = 'linear-gradient(135deg, #ffe082 0%, #ff9800 100%)';
            textColor = '#222';
        } else if (mode === 'retry') {
            status = `<strong>[🔁 RETRY ${retryCount}/${CONFIG.autoRetry.maxAttempts}]</strong><br>Auto-retry...`;
            bgColor = 'linear-gradient(135deg, #ffeb3b 0%, #ffc107 100%)';
            textColor = '#222';
        } else if (mode === 'manual-refresh') {
            status = `<strong>[⚠️ MANUAL]</strong><br>Max retry reached!<br>Ctrl+R untuk retry!`;
            bgColor = 'linear-gradient(135deg, #ff9800 0%, #ff5722 100%)';
        } else if (mode === 'stopped') {
            status = `<strong>[⏹️ STOP]</strong><br>Ganti hari`;
            bgColor = 'linear-gradient(135deg, #424242 0%, #212121 100%)';
        } else if (!window.location.search.includes('site=')) {
            status = `<strong>[v10 AUTO-CLICK]</strong><br>⏱️ <b>${String(displayMins).padStart(2,'0')}:${String(displaySecs).padStart(2,'0')}.${String(ms).padStart(3,'0')}</b><br>Site: ${siteSelected}`;
        } else if (diff > 0 && !autoSubmitDone) {
            status = `<strong>[v10 READY+RETRY]</strong><br>⏱️ <b>${String(displayMins).padStart(2,'0')}:${String(displaySecs).padStart(2,'0')}.${String(ms).padStart(3,'0')}</b><br>S: ${slotOk} | C: ${captchaOk}`;
        } else if (isPastTargetTime()) {
            status = `<strong>[v10 RETRY OK]</strong><br>Manual submit ready!`;
        } else {
            status = `<strong>[v10 OK]</strong>`;
        }

        if (banner && document.body.contains(banner)) {
            banner.innerHTML = status;
            banner.style.background = bgColor;
            banner.style.color = textColor;
        }
    }
})();
