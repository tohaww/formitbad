<!-- CENTERED NOTIFICATION POPUP MODAL -->
<div
    id="centerAlertModal"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-[100] flex items-center justify-center p-4 hidden opacity-0 transition-opacity duration-200"
>
    <div
        id="centerAlertCard"
        class="bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl border border-slate-100 transform scale-95 transition-transform duration-200 text-center"
    >
        <div id="centerAlertIconBox" class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-4 border border-emerald-100 shadow-xs">
            <svg id="centerAlertIconSvg" class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/>
            </svg>
        </div>
        <h3 id="centerAlertTitle" class="text-base font-extrabold text-slate-900 mb-1.5">Berhasil</h3>
        <p id="centerAlertMessage" class="text-xs text-slate-600 mb-6 leading-relaxed whitespace-pre-line"></p>
        <button
            type="button"
            id="btnCenterAlertOk"
            onclick="closeCenterAlert()"
            class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition shadow-md shadow-emerald-600/20"
        >
            OK
        </button>
    </div>
</div>

<script>
    let centerAlertResolve = null;

    function showCenterAlert({ title, message, type = 'success', buttonText = 'OK' }) {
        return new Promise((resolve) => {
            centerAlertResolve = resolve;

            const modal = document.getElementById('centerAlertModal');
            const card = document.getElementById('centerAlertCard');
            const iconBox = document.getElementById('centerAlertIconBox');
            const iconSvg = document.getElementById('centerAlertIconSvg');
            const titleEl = document.getElementById('centerAlertTitle');
            const msgEl = document.getElementById('centerAlertMessage');
            const okBtn = document.getElementById('btnCenterAlertOk');

            const presets = {
                success: {
                    defaultTitle: 'Berhasil',
                    iconBoxClass: 'w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-4 border border-emerald-100 shadow-xs',
                    iconPath: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/>',
                    btnClass: 'w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition shadow-md shadow-emerald-600/20',
                },
                error: {
                    defaultTitle: 'Terjadi Kesalahan',
                    iconBoxClass: 'w-14 h-14 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mx-auto mb-4 border border-rose-100 shadow-xs',
                    iconPath: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
                    btnClass: 'w-full py-2.5 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs transition shadow-md shadow-rose-600/20',
                },
                warning: {
                    defaultTitle: 'Perhatian',
                    iconBoxClass: 'w-14 h-14 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center mx-auto mb-4 border border-amber-100 shadow-xs',
                    iconPath: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>',
                    btnClass: 'w-full py-2.5 px-4 rounded-xl bg-orange-500 hover:bg-orange-600 text-white font-bold text-xs transition shadow-md shadow-orange-500/20',
                },
                info: {
                    defaultTitle: 'Informasi',
                    iconBoxClass: 'w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4 border border-blue-100 shadow-xs',
                    iconPath: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
                    btnClass: 'w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs transition shadow-md shadow-blue-600/20',
                },
            };

            const preset = presets[type] || presets.info;
            iconBox.className = preset.iconBoxClass;
            iconSvg.innerHTML = preset.iconPath;
            titleEl.textContent = title || preset.defaultTitle;
            msgEl.textContent = message || '';
            okBtn.textContent = buttonText;
            okBtn.className = preset.btnClass;

            modal.classList.remove('hidden');
            requestAnimationFrame(() => {
                modal.classList.remove('opacity-0');
                card.classList.remove('scale-95');
                card.classList.add('scale-100');
                okBtn.focus();
            });
        });
    }

    function closeCenterAlert() {
        const modal = document.getElementById('centerAlertModal');
        const card = document.getElementById('centerAlertCard');
        if (!modal || modal.classList.contains('hidden')) return;

        modal.classList.add('opacity-0');
        card.classList.remove('scale-100');
        card.classList.add('scale-95');

        setTimeout(() => {
            modal.classList.add('hidden');
            if (centerAlertResolve) {
                centerAlertResolve();
                centerAlertResolve = null;
            }
        }, 200);
    }

    document.getElementById('centerAlertModal')?.addEventListener('click', (e) => {
        if (e.target === e.currentTarget) closeCenterAlert();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeCenterAlert();
    });
</script>
