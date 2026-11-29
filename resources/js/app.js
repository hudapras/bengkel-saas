import Alpine from 'alpinejs';

/**
 * Formatter & State Komponen Input Angka / Nominal Standar Indonesia (id-ID)
 * Mencegah kesalahan kelebihan angka nol ('0') dengan pemisah ribuan titik otomatis,
 * koma desimal Indonesia, seleksi otomatis angka '0' awal, dan indikator besaran Rupiah (rb/jt/M).
 */
Alpine.data('bmsNumberInput', (config = {}) => ({
    rawValue: config.initial ?? '',
    displayValue: '',
    mode: config.mode ?? 'integer', // 'currency' | 'integer' | 'decimal' | 'year'
    decimals: Boolean(config.decimals ?? false),
    maxDecimals: Number(config.maxDecimals ?? 2),

    init() {
        this.syncFromRaw(this.rawValue);
    },

    syncFromRaw(val) {
        if (val === null || val === undefined || val === '') {
            this.rawValue = '';
            this.displayValue = '';
            return;
        }

        const str = String(val).trim();
        if (this.mode === 'year') {
            const cleanYear = str.replace(/\D/g, '').slice(0, 4);
            this.rawValue = cleanYear;
            this.displayValue = cleanYear;
            return;
        }

        const num = Number(str.replace(',', '.'));
        if (Number.isNaN(num)) {
            this.rawValue = '';
            this.displayValue = '';
            return;
        }

        if (!this.decimals) {
            const rounded = Math.round(num);
            this.rawValue = String(rounded);
            this.displayValue = this.formatThousands(String(Math.abs(rounded)), rounded < 0);
        } else {
            const fixed = Number(num.toFixed(this.maxDecimals));
            const parts = String(fixed).split('.');
            const intDigits = parts[0].replace('-', '');
            const decPart = parts[1] ?? '';
            this.rawValue = String(fixed);
            this.displayValue = this.formatThousands(intDigits, fixed < 0) + (decPart ? ',' + decPart : '');
        }
    },

    onInput(event) {
        const input = event.target;
        const rawTyped = input.value;

        if (rawTyped.trim() === '') {
            this.rawValue = '';
            this.displayValue = '';
            return;
        }

        if (this.mode === 'year') {
            const yearDigits = rawTyped.replace(/\D/g, '').slice(0, 4);
            this.rawValue = yearDigits;
            this.displayValue = yearDigits;
            return;
        }

        if (!this.decimals) {
            // Hapus semua karakter non-angka dan cegah angka nol berlebih di depan (mis. '0150000' -> '150000')
            let digits = rawTyped.replace(/\D/g, '');
            digits = digits.replace(/^0+(?=\d)/, '');
            this.rawValue = digits;
            this.displayValue = digits === '' ? '' : this.formatThousands(digits, false);
            return;
        }

        // Mode desimal Indonesia: titik ribuan dihapus, koma menjadi pemisah desimal
        let cleaned = rawTyped.replace(/\./g, '').replace(/[^0-9,]/g, '');
        const commaParts = cleaned.split(',');
        let intDigits = (commaParts[0] || '0').replace(/^0+(?=\d)/, '');
        if (intDigits === '') intDigits = '0';

        const hasComma = commaParts.length > 1;
        const decDigits = hasComma ? commaParts.slice(1).join('').slice(0, this.maxDecimals) : '';

        this.rawValue = decDigits !== '' ? `${intDigits}.${decDigits}` : intDigits;
        this.displayValue = this.formatThousands(intDigits, false) + (hasComma ? ',' + decDigits : '');
    },

    onFocus(event) {
        // Jika nilai saat ini '0', pilih seluruh teks agar ketikan baru langsung menggantikan '0' (tidak menambah nol!)
        if (this.rawValue === '0') {
            requestAnimationFrame(() => event.target.select());
        }
    },

    formatThousands(digits, isNegative = false) {
        if (!digits) return '';
        const formatted = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return isNegative ? `-${formatted}` : formatted;
    },

    get magnitudeLabel() {
        if (this.mode !== 'currency' || !this.rawValue) return '';
        const val = Number(this.rawValue);
        if (!Number.isFinite(val) || val < 1000) return '';
        if (val >= 1_000_000_000) {
            return (val / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' M';
        }
        if (val >= 1_000_000) {
            return (val / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' jt';
        }
        return (val / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' rb';
    },
}));

window.Alpine = Alpine;
Alpine.start();

// Loading state otomatis saat form dikirim untuk mencegah duplikasi klik
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
    }
    const submitBtn = event.submitter instanceof HTMLElement
        ? event.submitter
        : form.querySelector('button[type="submit"]');
    if (submitBtn && !submitBtn.disabled) {
        // Salin name/value tombol submit bila menggunakan name="decision" sebelum dinonaktifkan
        if (submitBtn.getAttribute('name')) {
            const hiddenAction = document.createElement('input');
            hiddenAction.type = 'hidden';
            hiddenAction.name = submitBtn.getAttribute('name');
            hiddenAction.value = submitBtn.getAttribute('value') ?? '';
            form.appendChild(hiddenAction);
        }
        submitBtn.disabled = true;
        submitBtn.dataset.originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = 'Memproses...';
    }
});
