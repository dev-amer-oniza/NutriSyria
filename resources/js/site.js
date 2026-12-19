import Alpine from 'alpinejs';

/**
 * A message that closes itself after `timeout` ms (0 = stays until closed). Pointing at it
 * or focusing inside it pauses the countdown, so it never vanishes while being read.
 */
/**
 * Onboarding, "your activity": the day's choice shows the work-days question for a job or
 * study, and the exercise rows grow and shrink (up to max). The server checks everything.
 */
/**
 * The set-up steps keep what the person filled in this tab's sessionStorage until they press
 * "التالي" (the owner's decision 4a), so a call or a lost connection does not cost the answers.
 * A draft is written only when it differs from what the page came with, it is read back only
 * when the server did not just return the form with errors (that input is newer), and the key
 * carries the person's id. Storage may be refused (private mode): every call is guarded.
 */
const drafts = {
    read(key) {
        try {
            const value = window.sessionStorage.getItem(key);
            return value ? JSON.parse(value) : null;
        } catch {
            return null;
        }
    },
    write(key, value) {
        try {
            window.sessionStorage.setItem(key, JSON.stringify(value));
        } catch {
            // Not kept; the form still works.
        }
    },
    clear(key) {
        try {
            window.sessionStorage.removeItem(key);
        } catch {
            // Nothing to clear.
        }
    },
};

/** Adds the draft behaviour to a step: snapshot() and restore(data) say what is kept. */
const withDraft = (step) => ({
    restored: false,
    initial: null,
    startDraft() {
        this.initial = JSON.stringify(this.snapshot());
        const saved = this.sent ? null : drafts.read(this.draftKey);
        if (saved && JSON.stringify(saved) !== this.initial) {
            this.restore(saved);
            this.restored = true;
        }
    },
    saveDraft() {
        if (this.initial === null) return;
        const now = JSON.stringify(this.snapshot());
        if (now === this.initial) drafts.clear(this.draftKey);
        else drafts.write(this.draftKey, JSON.parse(now));
    },
    clearDraft() {
        drafts.clear(this.draftKey);
    },
    discard() {
        this.restore(JSON.parse(this.initial));
        this.clearDraft();
        this.restored = false;
    },
    ...step,
});

const latinDigits = (value) => String(value ?? '')
    .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
    .replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
    .replace(/[٫,]/g, '.')
    .trim();

/**
 * The body step: each number is checked against the server's own limits once the person
 * leaves the field (or right away when it was wrong), so a slip like 17 for 170 shows at once.
 */
Alpine.data('bodyStep', (state) => withDraft({
    ...state,
    touched: {},
    init() {
        this.startDraft();
    },
    snapshot() {
        return { ...this.values };
    },
    restore(data) {
        this.values = { ...this.values, ...data };
    },
    touch(name) {
        if (this.values[name] !== '') this.touched[name] = true;
    },
    problem(name) {
        if (!this.touched[name]) return '';
        const raw = latinDigits(this.values[name]);
        const [min, max] = this.limits[name];
        const value = Number(raw);
        const whole = name !== 'birth_year' || /^\d+$/.test(raw);
        return raw !== '' && Number.isFinite(value) && whole && value >= min && value <= max ? '' : this.messages[name];
    },
}));

/** The allergy step: "ما عندي حساسية" and the allergies exclude each other; consent follows a choice. */
Alpine.data('healthStep', (state) => withDraft({
    ...state,
    init() {
        this.startDraft();
    },
    snapshot() {
        return { chosen: [...this.chosen], none: this.none, consent: this.consent };
    },
    restore(data) {
        this.chosen = [...(data.chosen || [])];
        this.none = Boolean(data.none);
        this.consent = Boolean(data.consent);
    },
}));

/**
 * The activity step: the day, and the sport question as taps (the training days, the sports,
 * and for each how many of those days and minutes), with a live summary of the answers and the
 * extra the sports add a day, worked out like EnergyCalculator::exercise from each sport's extra
 * an hour (SportAnswers::extraPerHour). With one training day, or one sport, the sport's days are
 * the training days, so that question is not asked.
 */
const dayCount = (n) => (n === 1 ? 'يوم واحد' : n === 2 ? 'يومين' : `${n} أيام`);

Alpine.data('activityStep', (state) => withDraft({
    ...state,
    init() {
        this.startDraft();
        // Fewer training days than a sport's: bring the sport down with them.
        this.$watch('days', (n) => Object.values(this.sports).forEach((s) => { if (s.days > n) s.days = n; }));
    },
    snapshot() {
        return { day: this.day, workDays: this.workDays, days: this.days, chosen: [...this.chosen], sports: JSON.parse(JSON.stringify(this.sports)), goal: this.goal, more: this.more };
    },
    restore(data) {
        Object.assign(this, { ...data, chosen: [...(data.chosen || [])], sports: { ...this.sports, ...(data.sports || {}) } });
    },
    hasWorkDays() {
        return this.workDayKinds.includes(this.day);
    },
    asksDays() {
        return this.days > 1 && this.chosen.length > 1;
    },
    daysOf(key) {
        return this.asksDays() ? (this.sports[key]?.days || 0) : this.days;
    },
    ofDays() {
        return this.days === 2 ? 'هاليومين' : `هالـ${this.days} أيام`;
    },
    allDaysText(key) {
        return this.days === 1 ? `${this.asks[key]} يوم واحد بالأسبوع.` : `${this.asks[key]} كل أيام تمرينك (${dayCount(this.days)}).`;
    },
    remove(key) {
        this.chosen = this.chosen.filter((k) => k !== key);
    },
    iconOf(key) {
        return this.$root.querySelector(`template[data-sport-icon="${key}"]`)?.innerHTML || '';
    },
    dayIconOf(day) {
        return this.$root.querySelector(`template[data-day-icon="${day}"]`)?.innerHTML || '';
    },
    dayCountText(n) {
        return dayCount(n);
    },
    minutesText(key) {
        const minutes = this.sports[key]?.minutes || 0;
        if (!minutes) return 'كم دقيقة؟';
        return minutes >= 90 ? '90 دقيقة وأكتر' : `${minutes} دقيقة كل مرة`;
    },
    extra() {
        if (!(this.days > 0)) return 0;
        const kcal = this.chosen.reduce((sum, key) => {
            const minutes = this.sports[key]?.minutes || 0;
            return sum + (this.perHour[key] || 0) * this.daysOf(key) * minutes / 60 / 7;
        }, 0);
        return Math.round(kcal / 5) * 5;
    },
}));

Alpine.data('flash', (timeout) => ({
    open: true,
    paused: false,
    remaining: timeout,
    startedAt: 0,
    timer: null,

    init() {
        if (timeout > 0) this.start();
    },

    start() {
        this.startedAt = Date.now();
        this.timer = setTimeout(() => this.close(), this.remaining);
    },

    pause() {
        if (!this.timer) return;
        clearTimeout(this.timer);
        this.timer = null;
        this.remaining -= Date.now() - this.startedAt;
        this.paused = true;
    },

    resume() {
        if (!this.open || !this.paused) return;
        this.paused = false;
        this.start();
    },

    close() {
        clearTimeout(this.timer);
        this.open = false;
    },
}));

/**
 * The notification bell: opens a list of the latest notices, refreshes every minute while
 * the tab is visible (and when it comes back into view), marks all as read, deletes one
 * notice, or clears them all (after a second click to confirm).
 */
Alpine.data('bell', (initial, urls) => ({
    open: false,
    confirming: false,
    unread: initial.unread,
    items: initial.items,
    timer: null,

    init() {
        this.timer = setInterval(() => this.refresh(), 60000);
        document.addEventListener('visibilitychange', () => this.refresh());
    },

    destroy() {
        clearInterval(this.timer);
    },

    toggle() {
        this.open = !this.open;
        if (this.open) this.refresh();
    },

    async refresh() {
        if (document.hidden) return;
        try {
            const response = await fetch(urls.feed, { headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            this.unread = data.unread;
            this.items = data.items;
        } catch {
            // Offline for a moment: keep what is shown.
        }
    },

    send(url, method) {
        const token = this.$root.querySelector('input[name=_token]')?.value;
        return fetch(url, { method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
    },

    async readAll() {
        const response = await this.send(urls.read, 'POST');
        if (response.ok) {
            this.unread = 0;
            this.items = this.items.map((item) => ({ ...item, read: true }));
        }
    },

    /** Removed at once; the server's answer (the next ten) refills the list. */
    async remove(item) {
        this.items = this.items.filter((one) => one.id !== item.id);
        if (!item.read) this.unread = Math.max(0, this.unread - 1);
        try {
            const response = await this.send(item.delete, 'DELETE');
            if (response.ok) {
                const data = await response.json();
                this.unread = data.unread;
                this.items = data.items;
            }
        } catch {
            this.refresh();
        }
    },

    async clearAll() {
        const response = await this.send(urls.clear, 'DELETE');
        this.confirming = false;
        if (response.ok) {
            this.unread = 0;
            this.items = [];
        }
    },
}));

/** Arabic search key, as App\Services\Import\ArabicNormalizer: "ارز" finds "أرز". */
function normalizeArabic(text) {
    return String(text ?? '')
        .trim()
        .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
        .replace(/[ً-ٰٟـ]/g, '')
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .toLowerCase()
        .replace(/\s+/g, ' ');
}

/**
 * "اطبخها على طريقتك": a kitchen dish's recipe, changed by the visitor. The ingredient list
 * comes once from the server's cache; "= … غ" is worked out here while typing, and the server
 * converts and analyses everything again on «حلّل». The draft stays in this tab only
 * (sessionStorage), never on the server.
 */
/** An image file made at most `max` px on its long side, as a WebP data URL (the original never leaves the device). */
function shrinkImage(file, max, quality) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(img.naturalWidth * scale);
            canvas.height = Math.round(img.naturalHeight * scale);
            canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(url);
            resolve(canvas.toDataURL('image/webp', quality));
        };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('unreadable image')); };
        img.src = url;
    });
}

/** "انسخ": a value copied in one tap (the payment account ID), with a short "انتسخ". */
Alpine.data('copyText', (value) => ({
    copied: false,
    async copy() {
        try {
            await navigator.clipboard.writeText(value);
        } catch {
            // Older browsers: select the shown text so a long-press copies it.
            const range = document.createRange();
            range.selectNodeContents(this.$root.querySelector('code'));
            window.getSelection().removeAllRanges();
            window.getSelection().addRange(range);
            document.execCommand('copy');
        }
        this.copied = true;
        setTimeout(() => { this.copied = false; }, 2500);
    },
}));

/**
 * The subscription receipt: a photo is shrunk in the browser (1600px WebP, still readable) before
 * it is sent, so a phone photo fits any server's upload limit; a PDF goes as it is. The form then
 * posts normally, and works the same without this script.
 */
Alpine.data('receiptForm', () => ({
    name: '',
    preview: null,
    busy: false,
    error: '',

    async pick(event) {
        const file = event.target.files[0];
        this.error = '';
        this.preview = null;
        this.name = file ? file.name : '';
        if (!file || !file.type.startsWith('image/')) return;

        this.busy = true;
        try {
            const url = await shrinkImage(file, 1600, 0.85);
            const blob = await (await fetch(url)).blob();
            const smaller = new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', { type: 'image/webp' });
            if (smaller.size < file.size) {
                const files = new DataTransfer();
                files.items.add(smaller);
                this.$refs.file.files = files.files;
            }
            this.preview = url;
        } catch {
            // An image the browser cannot open is sent as it is; the server checks it.
        } finally {
            this.busy = false;
        }
    },

    submit(event) {
        if (this.busy) {
            event.preventDefault();
            return;
        }
        this.busy = true;
    },
}));

Alpine.data('customRecipe', (config) => ({
    ingredients: [],
    byId: {},
    loading: true,
    // What the page holds: 'blank' (a new meal), 'dish' (a kitchen dish) or 'saved' (one of
    // "وجباتي", opened from its page); picking: the kitchen's list is open ('dish').
    start: config.start,
    picking: false,
    name: '',
    lines: [],
    servings: 1,
    weightAfter: null,
    maxLines: config.maxLines,
    busy: false,
    error: '',
    resultHtml: '',
    nextKey: 1,
    eating: false,
    eatError: '',
    applied: config.applied ?? null,
    // "ما لقيت المكوّن؟"
    asking: false,
    askName: '',
    asked: '',
    askError: '',
    askBusy: false,
    // The free trials, as the server counts them (CalculatorTrials); null for a guest.
    trials: config.trials ?? null,
    // The meal's photo: made small in the browser and kept with the draft, never sent.
    photo: null,
    ourPhoto: config.ourPhoto ?? null,
    photoError: '',
    // "وجباتي": the saved meal being edited (after a first save, the one just kept), and whether
    // ourPhoto is its photo on our server (kept unless removed) rather than a kitchen dish's.
    savedId: config.savedId ?? null,
    savedPhoto: Boolean(config.savedId && config.ourPhoto),
    saving: false,
    saveMsg: '',
    saveError: '',
    saveFull: false,
    // The kitchen dish being edited (changes on this page with "من المطبخ السوري"), and our
    // recipe of it for "ارجع لوصفتنا".
    from: config.from ?? null,
    fromName: config.fromName ?? '',
    original: config.original ?? null,
    // Something else was opened on this page: what the server drew for the first meal no longer applies.
    switched: false,
    dishError: '',
    // "وصفة جديدة" or another dish while this one is not kept: the step waiting for the answer.
    leaving: null,
    // The recipe as last kept in "وجباتي", to know whether it changed since.
    keptAs: config.savedId ? 'opened' : null,
    // "صوّر واكتب شو أكلت": the words, the answer (dish, missing, notes), and the plate's size and
    // oil as asked after it; base holds each filled line's amount before any of them.
    scanText: '',
    scanBusy: false,
    scanError: '',
    scanned: null,
    size: 'normal',
    seenSize: 'normal',
    oil: 'normal',

    async init() {
        // A draft comes back only when this same page is reloaded or reached with "back"; opened
        // anew (from the menu, "حاسبتي") it starts on a new meal (the owner's request).
        const nav = performance.getEntriesByType?.('navigation')?.[0]?.type;
        if (this.start === null && nav !== 'reload' && nav !== 'back_forward') this.forget();
        const kept = this.saved();
        if (kept?.from && !config.from && !config.savedId) {
            // A kitchen dish opened on this page, then the page reloaded: the same dish again.
            this.from = kept.from;
            this.fromName = kept.from_name ?? '';
            this.start = 'dish';
            this.switched = true;
            this.load(kept);
        } else if (this.start === 'saved') {
            this.load(kept ?? config.recipe);
        } else if (this.start === 'dish') {
            // A suggestion opened from the meal page ("اطبخها هكذا") starts from it, not the kept draft.
            this.load(this.applied ? config.recipe : (kept ?? config.recipe));
        } else {
            // No "ابدأ من…" any more (the owner's request): a new meal, or the draft on a reload.
            this.start = 'blank';
            this.load(kept ?? this.blank());
        }
        // The trial this meal's last analysis went to, kept with the draft so a reload edits it still.
        if (this.trials && kept?.trial && !this.applied) this.trials.trial = kept.trial;
        this.$watch('lines', () => this.save(), { deep: true });
        ['servings', 'weightAfter', 'name', 'photo'].forEach((field) => this.$watch(field, () => this.save()));
        try {
            const response = await fetch(config.ingredientsUrl, { headers: { Accept: 'application/json' } });
            this.ingredients = await response.json();
            this.byId = Object.fromEntries(this.ingredients.map((item) => [item.id, item]));
        } catch {
            this.error = 'تعذّر تحميل قائمة المكوّنات. حدّث الصفحة.';
        } finally {
            this.loading = false;
        }
    },

    load(recipe) {
        this.name = recipe.name ?? '';
        this.photo = recipe.photo ?? null;
        this.lines = recipe.lines.map((line) => this.line(line));
        this.servings = recipe.servings || 1;
        this.weightAfter = recipe.weight_after || null;
    },

    blank() {
        return { name: '', lines: [{ amount: null }], servings: 1, weight_after: null };
    },

    /** The bar's "بدأت من: …". */
    startedText() {
        if (this.savedId) return this.name.trim() || config.savedName || 'وجبتي';
        if (this.from) return this.fromName + ' (وصفتنا)';
        return 'وجبة جديدة';
    },

    /** Something written: a name or at least one ingredient chosen. */
    hasContent() {
        return this.name.trim() !== '' || this.lines.some((line) => line.record_id);
    },

    /** Written and not kept as it is now (a meal opened from "وجباتي" counts as kept until changed). */
    unsaved() {
        if (!this.hasContent()) return false;
        const now = this.recipeKey();
        if (this.keptAs === 'opened') this.keptAs = now;
        return this.keptAs !== now;
    },

    recipeKey() {
        const { lines, servings, weight_after, name } = this.payload();
        return JSON.stringify({ lines, servings, weight_after, name });
    },

    /** "وصفة جديدة": a blank meal on this same page, after asking about one not kept. */
    newRecipe() {
        this.ask(() => this.begin(this.blank(), { from: null, fromName: '', original: null, photo: null }));
    },

    /** One of the kitchen's dishes, loaded here (no new page), after asking about one not kept. */
    chooseDish(id) {
        this.dishError = '';
        this.ask(async () => {
            try {
                const response = await fetch(config.dishUrl.replace('__id__', id), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('not found');
                const dish = await response.json();
                this.begin(dish.recipe, { from: dish.id, fromName: dish.name, original: dish.recipe, photo: dish.image });
                window.history.replaceState(null, '', config.calculatorUrl + '?from=' + dish.id);
            } catch {
                this.dishError = 'ما قدرنا نفتح هالأكلة. جرّب مرة تانية.';
            }
        });
    },

    ask(step) {
        if (this.start && this.unsaved()) {
            this.saveError = '';
            this.leaving = step;
            return;
        }
        step();
    },

    leave() {
        const step = this.leaving;
        this.leaving = null;
        step?.();
    },

    async saveThenLeave() {
        await this.saveMeal();
        if (this.saveMsg) this.leave();
    },

    /** Starts the page over on $recipe: nothing of the meal before stays (its trial, result, kept meal, photo). */
    begin(recipe, { from, fromName, original, photo }) {
        this.forget();
        this.switched = true;
        this.start = from ? 'dish' : 'blank';
        this.from = from;
        this.fromName = fromName;
        this.original = original;
        this.applied = null;
        this.savedId = null;
        this.savedPhoto = false;
        this.keptAs = null;
        this.ourPhoto = photo;
        this.load(recipe);
        this.photo = null;
        this.picking = false;
        if (this.trials) this.trials.trial = null; // a new meal: its first analysis starts a new trial
        this.resultHtml = '';
        this.error = '';
        this.saveMsg = '';
        if (!from) window.history.replaceState(null, '', config.calculatorUrl);
        this.$nextTick(() => this.$root.querySelector('.ns-calc-started')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },

    /** A photo picked from the phone or computer: an image, made at most 900px and WebP, kept on this device. */
    async pickPhoto(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        this.photoError = '';
        if (!file) return;
        if (!file.type.startsWith('image/')) {
            this.photoError = 'اختار صورة (JPG أو PNG أو WebP).';
            return;
        }
        if (file.size > 15 * 1024 * 1024) {
            this.photoError = 'الصورة كبيرة كتير. اختار وحدة أصغر من 15 ميغا.';
            return;
        }
        try {
            this.photo = await shrinkImage(file, 900, 0.8);
        } catch {
            this.photoError = 'ما قدرنا نفتح هالصورة. جرّب صورة تانية.';
        }
    },

    removePhoto() {
        if (this.photo) {
            this.photo = null;
        } else if (this.savedPhoto) {
            this.ourPhoto = null; // a kept meal's photo goes when it is saved again
        }
    },

    /**
     * "احفظ بوجباتي": the recipe goes as for an analysis (the server works its values out again),
     * with a new photo as the browser made it, or the kept one left as it is.
     */
    async saveMeal() {
        this.saveError = '';
        this.saveMsg = '';
        this.saveFull = false;
        // Kept only once analysed (an analysis, as the button below counts it), so its values are real.
        if (!this.resultHtml) {
            await this.analyze();
            if (!this.resultHtml) {
                this.saveError ||= this.error || (this.usedUp() ? 'خلصت تجاربك المجانية. اشترك لتحسب وتحفظ وجباتك.' : '');
                return;
            }
        }
        this.saving = true;
        const photo = this.photo && this.photo.startsWith('data:') ? this.photo : null;
        try {
            const response = await fetch(config.saveUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.$root.querySelector('input[name=_token]')?.value,
                },
                body: JSON.stringify({ ...this.payload(), saved: this.savedId, photo, keep_photo: Boolean(this.savedPhoto && this.ourPhoto) }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                this.saveError = first || data.message || 'تعذّر الحفظ. حاول مرة تانية.';
                this.saveFull = Boolean(data.full);
                return;
            }
            this.savedId = data.id;
            if (photo) {
                // Kept on our server now: the next save leaves it as it is.
                this.ourPhoto = photo;
                this.photo = null;
            }
            this.savedPhoto = Boolean(this.ourPhoto);
            this.keptAs = this.recipeKey();
            this.saveMsg = data.message;
        } catch {
            this.saveError = 'لا اتصال الآن. حاول بعد قليل.';
        } finally {
            this.saving = false;
        }
    },

    /**
     * How much the words say, for the meter: an amount, how it was cooked, and what came with it
     * (the photo counts for the amount). Nothing is sent for it; it only invites more words.
     */
    clarity() {
        const text = this.scanText;
        const amount = /[0-9٠-٩]|واحد|وحدة|تنين|اتنين|تلات|ثلاث|أربع|اربع|نص|ربع|صحن|كاسة|كوب|ملعقة|رغيف|حبة|حبات|أصابع|اصابع|قطع|قطعة|صغير|كبير|وسط/.test(text) || Boolean(this.photo);
        const cooked = /مقلي|مقلية|مشوي|مشوية|فرن|مسلوق|مسلوقة|نيء|مطبوخ|مقرمش|كرسبي|قلي|شوي|زيت|سمنة|زبدة|صلصة|صوص/.test(text);
        const sides = /\sمع\s|\sو|،/.test(' ' + text) || text.trim().split(/\s+/).length >= 6;
        const score = [amount, cooked, sides].filter(Boolean).length;
        const tips = [];
        if (!amount) tips.push('الكمية (3 أصابع، صحن كبير)');
        if (!cooked) tips.push('طريقة الطبخ (مقلي، مشوي، بالفرن)');
        if (!sides) tips.push('شو معه (رز، بطاطا، صلصة)');
        const level = text.trim() === '' && !this.photo ? 0 : score;
        return { level, label: ['ما كتبت شي', 'قليل', 'منيح', 'ممتاز'][level], tips };
    },

    /** "عبّيلي الوصفة": the photo (small, already redrawn) and the words go; our lines come back. */
    async scan() {
        this.scanError = '';
        this.scanBusy = true;
        const photo = this.photo && this.photo.startsWith('data:') ? this.photo : null;
        try {
            const response = await fetch(config.scanUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.$root.querySelector('input[name=_token]')?.value,
                },
                body: JSON.stringify({ description: this.scanText.trim() || null, photo }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                this.scanError = first || data.message || 'ما قدرنا نعبّي الوصفة. جرّب مرة تانية.';
                return;
            }
            this.fillFromScan(data);
        } catch {
            this.scanError = 'لا اتصال الآن. حاول بعد قليل.';
        } finally {
            this.scanBusy = false;
        }
    },

    /** A new meal of the filled lines: its own (not a kitchen dish), one portion, analysed as a new trial. */
    fillFromScan(plate) {
        const lines = plate.lines.map((line) => this.line({ ...line, base: line.amount }));
        this.lines = lines.length ? lines : [this.line({ amount: null })];
        if (!this.name.trim() && plate.dish) this.name = plate.dish;
        this.servings = 1;
        this.weightAfter = null;
        this.from = null;
        this.applied = null;
        this.resultHtml = '';
        if (this.trials) this.trials.trial = null;
        this.seenSize = plate.size || 'normal';
        this.size = this.seenSize;
        this.oil = 'normal';
        this.scanned = { dish: plate.dish, missing: plate.missing ?? [], notes: plate.notes ?? [] };
        this.$nextTick(() => document.getElementById('calc-ingredients')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },

    resize(size) {
        this.size = size;
        this.rescale();
    },

    reoil(oil) {
        this.oil = oil;
        this.rescale();
    },

    /** Each filled line from its first amount: the size the person says over the one the model saw, and the oil on fat lines. */
    rescale() {
        const sizes = config.scanSizes, oils = config.scanOil;
        const factor = (sizes[this.size] ?? 1) / (sizes[this.seenSize] ?? 1);
        this.lines.forEach((line) => {
            if (line.base === null) return;
            const amount = line.base * factor * (line.fat ? (oils[this.oil] ?? 1) : 1);
            const unit = this.unitOf(line);
            line.amount = unit && unit.grams === 1 ? Math.max(1, Math.round(amount)) : Math.max(0.5, Math.round(amount * 2) / 2);
        });
        this.resultHtml = '';
    },

    matchesDish(name, query) {
        const q = normalizeArabic(query);
        return q === '' || normalizeArabic(name).includes(q);
    },

    line(data = {}) {
        return {
            key: this.nextKey++,
            record_id: data.record_id ?? null,
            unit_id: data.unit_id ?? null,
            amount: data.amount ?? null,
            portion_id: data.portion_id ?? null,
            after: Boolean(data.after),
            // Filled from a photo and words: the amount before size and oil, and the checks.
            base: data.base ?? null,
            fat: Boolean(data.fat),
            check: Boolean(data.check),
            query: '',
            open: false,
        };
    },

    saved() {
        try {
            return JSON.parse(sessionStorage.getItem(config.storageKey));
        } catch {
            return null;
        }
    },

    save() {
        if (!this.start) return;
        try {
            sessionStorage.setItem(config.storageKey, JSON.stringify({
                name: this.name,
                lines: this.lines.map(({ record_id, unit_id, amount, portion_id, after }) => ({ record_id, unit_id, amount, portion_id, after })),
                servings: this.servings,
                weight_after: this.weightAfter,
                trial: this.trials?.trial ?? null,
                photo: this.photo,
                from: this.from,
                from_name: this.fromName,
            }));
        } catch {
            // Private mode or full storage (a big photo): the draft simply is not kept.
        }
    },

    forget() {
        try { sessionStorage.removeItem(config.storageKey); } catch { /* nothing kept */ }
    },

    reset() {
        const photo = this.photo; // "ارجع لوصفتنا" brings our recipe back, not away their photo
        this.forget();
        this.load(this.original ?? config.recipe ?? this.blank());
        this.photo = photo;
        this.applied = null;
        this.resultHtml = '';
        this.error = '';
    },

    // "جرّبها" in the result (step 6): the same cut applied to the meal being edited, then
    // analysed again. An amount cut the way the server cuts it (CalculatorController::scaled).
    apply(change) {
        const fractions = { '0.75': 'بثلاثة أرباع الكمية', '0.6667': 'بثلثي الكمية', '0.5': 'بنصف الكمية' };
        const said = [];
        change.c.forEach((cut) => {
            const matches = (line) => this.byId[line.record_id]?.name === cut.i && Boolean(line.after) === Boolean(cut.a);
            if (cut.k <= 0) {
                this.lines = this.lines.filter((line) => !matches(line));
            } else {
                this.lines.forEach((line) => {
                    if (!matches(line) || !(line.amount > 0)) return;
                    const amount = line.amount * cut.k;
                    line.amount = amount >= 10 ? Math.round(amount) : Math.max(0.5, Math.round(amount * 2) / 2);
                });
            }
            const name = cut.i + (cut.a ? ' على الوجه' : '');
            said.push(cut.k <= 0 ? 'بلا ' + name : name + ' ' + (fractions[String(cut.k)] ?? 'بكمية أقل'));
        });
        this.applied = said.join('، و');
        this.weightAfter = null; // less of an ingredient weighs less: estimated again
        this.analyze();
    },

    label(id) {
        const item = this.byId[id];
        return item ? item.name + (item.form ? ' (' + item.form + ')' : '') : '';
    },

    matches(query) {
        const q = normalizeArabic(query);
        const found = q === '' ? this.ingredients : this.ingredients.filter((item) => item.search.includes(q));
        return found.slice(0, 12);
    },

    openSearch(line) {
        line.query = '';
        line.open = true;
    },

    closeLater(line) {
        setTimeout(() => { line.open = false; }, 150);
    },

    choose(line, option) {
        line.record_id = option.id;
        line.open = false;
        const units = option.units;
        if (!units.some((unit) => unit.id === line.unit_id)) {
            line.unit_id = units[0]?.id ?? null;
        }
        this.presetSize(line);
    },

    unitsOf(line) {
        return this.byId[line.record_id]?.units ?? [];
    },

    unitOf(line) {
        return this.unitsOf(line).find((unit) => unit.id === line.unit_id) ?? null;
    },

    choicesOf(line) {
        return this.unitOf(line)?.choices ?? [];
    },

    presetSize(line) {
        const unit = this.unitOf(line);
        const valid = unit?.choices.some((choice) => choice.id === line.portion_id);
        if (!valid) line.portion_id = unit?.default ?? null;
    },

    grams(line) {
        const unit = this.unitOf(line);
        if (!unit || !(line.amount > 0)) return null;
        const choice = unit.choices.find((c) => c.id === line.portion_id);
        const perUnit = choice ? choice.grams : unit.grams;
        return perUnit === null ? null : line.amount * perUnit;
    },

    gramsText(line) {
        if (!line.record_id) return 'اختر المكوّن';
        if (!this.unitOf(line)) return 'اختر الوحدة';
        if (this.choicesOf(line).length && !line.portion_id && this.unitOf(line).grams === null) return 'اختر حجم الحصة';
        const grams = this.grams(line);
        return grams === null ? 'اكتب الكمية' : '= ' + Math.round(grams * 10) / 10 + ' غرام';
    },

    totalGrams() {
        return this.lines.reduce((sum, line) => sum + (this.grams(line) ?? 0), 0);
    },

    totalText() {
        return 'المجموع ' + Math.round(this.totalGrams()) + ' غرام';
    },

    /** Without a cooked weight, said before analysing: what the servings will be worked out on. */
    weightNote() {
        if (this.start === 'dish') {
            return 'ما كتبت وزنها بعد الطبخ، فرح نقدّره بنسبة ما بتخسره وصفتنا بالطبخ. إذا وزنت طبختك، اكتب وزنها لتطلع الحصة مضبوطة.';
        }
        const total = Math.round(this.totalGrams());
        const each = this.servings > 0 ? Math.round(total / this.servings) : total;
        return 'ما كتبت وزنها بعد الطبخ، فرح نحسب على <strong>وزن المكوّنات قبل الطبخ</strong>'
            + (total > 0 ? ' (<span class="ns-num">' + total + '</span> غ، يعني الحصة حوالي <span class="ns-num">' + each + '</span> غ)' : '')
            + '. الطبخ بيغيّر الوزن، فإذا وزنت طبختك، اكتب وزنها لتطلع الحصة مضبوطة.';
    },

    add() {
        if (this.lines.length < this.maxLines) this.lines.push(this.line({ amount: 1 }));
    },

    remove(i) {
        this.lines.splice(i, 1);
    },

    /** The recipe as the server reads it (the numbers shown are never sent). */
    payload() {
        return {
            lines: this.lines.map(({ record_id, unit_id, amount, portion_id, after }) => ({ record_id, unit_id, amount, portion_id, after })),
            servings: this.servings,
            weight_after: this.weightAfter || null,
            from: this.from,
            name: this.name.trim() || null,
            trial: this.trials?.trial ?? null,
        };
    },

    usedUp() {
        const t = this.trials;
        return Boolean(t && !t.unlimited && t.trials_left === 0 && (!t.trial || t.edits_left === 0));
    },

    /** The counter above the button, in the person's terms. */
    trialsText() {
        const t = this.trials;
        if (!t || t.unlimited) return '';
        const n = (v) => '<strong class="ns-num">' + v + '</strong>';
        if (t.trial && t.edits_left > 0) {
            return 'بهالتجربة باقيلك ' + n(t.edits_left) + ' من ' + config.editsPerTrial + ' تعديلات · وباقيلك ' + n(t.trials_left) + ' تجارب جديدة';
        }
        if (t.trial) {
            return 'خلصت تعديلات هالتجربة. التحليل الجاي بيبلّش تجربة جديدة · باقيلك ' + n(t.trials_left) + ' من ' + config.freeTrials;
        }
        return 'عندك ' + n(t.trials_left) + ' من ' + config.freeTrials + ' تجارب مجانية · وبكل تجربة فيك تعدّل ' + config.editsPerTrial + ' مرات';
    },

    /** "ما لقيت المكوّن؟": a guest signs in first; the sheet keeps the meal being built as it is. */
    askFor(query) {
        if (!config.signedIn) {
            window.location.href = config.loginUrl;
            return;
        }
        this.asking = true;
        this.askName = (query || '').trim();
        this.asked = '';
        this.askError = '';
        this.$nextTick(() => this.$refs.askName?.focus());
    },

    async sendAsk(form) {
        const data = new FormData(form);
        this.askError = '';
        this.askBusy = true;
        try {
            const response = await fetch(config.requestUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.$root.querySelector('input[name=_token]')?.value,
                },
                body: JSON.stringify(Object.fromEntries(data)),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;
                this.askError = first || body.message || 'تعذّر الإرسال. حاول مرة تانية.';
                return;
            }
            this.asked = body.message;
            form.reset();
        } catch {
            this.askError = 'لا اتصال هلّق. حاول بعد شوي.';
        } finally {
            this.askBusy = false;
        }
    },

    /** "أكلتها" under "نتيجة طبختك": the recipe goes again, with the plate and the meal; the server analyses it once more. */
    async logEaten(form) {
        const data = new FormData(form);
        this.eatError = '';
        this.eating = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': data.get('_token'),
                },
                body: JSON.stringify({ ...this.payload(), eaten: data.get('eaten'), meal_type: data.get('meal_type') }),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok || !body.redirect) {
                const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;
                this.eatError = first || body.message || 'تعذّر التسجيل. حاول مرة أخرى.';
                return;
            }
            window.location.href = body.redirect;
        } catch {
            this.eatError = 'لا اتصال الآن. حاول بعد قليل.';
        } finally {
            this.eating = false;
        }
    },

    async analyze() {
        this.error = '';
        this.busy = true;
        try {
            const response = await fetch(config.analyzeUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.$root.querySelector('input[name=_token]')?.value,
                },
                body: JSON.stringify(this.payload()),
            });
            const data = await response.json().catch(() => ({}));
            if (data.trials) this.trials = data.trials;
            if (data.used_up) return; // the card that offers the subscription shows instead
            if (!response.ok) {
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                this.error = first || data.message || 'تعذّر التحليل. حاول مرة أخرى.';
                return;
            }
            this.save();
            this.saveMsg = '';
            this.saveError = '';
            this.resultHtml = data.html;
            this.$nextTick(() => this.$refs.result.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        } catch {
            this.error = 'لا اتصال الآن. حاول بعد قليل.';
        } finally {
            this.busy = false;
        }
    },
}));

/*
 * Tabs (the homepage's "مين إنت؟"): one panel at a time; the arrow keys move between the tabs,
 * the way they read (in RTL the next tab is on the left). Without JS every panel shows.
 */
Alpine.data('tabs', (first) => ({
    tab: first,

    move(event, step) {
        const tabs = [...this.$root.querySelectorAll('[role="tab"]')];
        const rtl = getComputedStyle(this.$root).direction === 'rtl';
        const at = tabs.indexOf(event.target.closest('[role="tab"]'));
        const next = tabs[(at + (rtl ? -step : step) + tabs.length) % tabs.length];
        next.focus();
        next.click();
    },
}));

/*
 * A search field that types its hints (owner's request): "اكتب اسم الوجبة…", then a restaurant,
 * then a brand, in the placeholder. It rests on the first hint while the field has focus or
 * text, and stops while it is off screen or the tab is hidden, so it costs nothing there.
 * Without JS, or for people who ask for less motion, the plain placeholder stays.
 */
const TYPE_MS = 75;
const WIPE_MS = 32;
const HOLD_MS = 1800;

function typeHints() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) return;

    document.querySelectorAll('input[data-typing]').forEach((input) => {
        let hints;
        try { hints = JSON.parse(input.dataset.typing); } catch { return; }
        if (!Array.isArray(hints) || hints.length === 0) return;

        let hint = 0;
        let shown = 0;
        let wiping = false;
        let visible = false;
        let timer = null;
        const later = (ms) => { timer = setTimeout(tick, ms); };

        function tick() {
            timer = null;
            if (!visible || document.hidden) return;
            if (input.value !== '' || document.activeElement === input) {
                input.placeholder = hints[0];
                shown = 0;
                wiping = false;
                return later(600);
            }
            const text = hints[hint];
            shown += wiping ? -1 : 1;
            input.placeholder = text.slice(0, shown) + (shown < text.length || wiping ? '|' : '');
            if (!wiping && shown === text.length) { wiping = true; return later(HOLD_MS); }
            if (wiping && shown === 0) { wiping = false; hint = (hint + 1) % hints.length; return later(350); }
            later(wiping ? WIPE_MS : TYPE_MS);
        }
        const resume = () => { if (!timer && visible && !document.hidden) later(250); };

        new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; resume(); }).observe(input);
        document.addEventListener('visibilitychange', resume);
        if (input.value === '') input.placeholder = '';
    });
}

/*
 * Life on the page (owner's request): sections rise into view, cards in a grid follow one
 * another, numbers count up and bars fill once they are seen. Only content that is already
 * on the page when it loads; nothing moves for people who ask for less motion.
 */
const GRIDS = '.ns-dishes, .ns-rests, .ns-nutris, .ns-explore__strip, .ns-services__grid, .ns-road__stops, .ns-steps, .ns-levels, .ns-method__levels, .ns-partners__benefits, .ns-daily';
const STAGGER_MS = 70;
const STAGGER_MAX = 6;
const COUNT_MS = 900;

function countUp(el) {
    const text = el.textContent.trim();
    const target = Number(text.replace(/,/g, ''));
    if (!Number.isFinite(target) || target === 0) return;

    const decimals = (text.split('.')[1] || '').length;
    const grouped = text.includes(',');
    const format = (n) => (grouped
        ? n.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
        : n.toFixed(decimals));
    const start = performance.now();

    const step = (now) => {
        const t = Math.min(1, (now - start) / COUNT_MS);
        el.textContent = format(target * (1 - Math.pow(1 - t, 3)));
        if (t < 1) requestAnimationFrame(step);
        else el.textContent = text;   // end on the server's exact figure
    };
    requestAnimationFrame(step);
}

function bringToLife() {
    const main = document.getElementById('main');
    if (!main || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const seen = new IntersectionObserver((entries) => {
        entries.forEach(({ isIntersecting, target }) => {
            if (!isIntersecting) return;
            seen.unobserve(target);

            if (target.classList.contains('ns-reveal')) {
                target.classList.add('is-in');
                // Once in, the element goes back to its own styles (hover lifts and all).
                const settle = () => target.classList.remove('ns-reveal', 'is-in');
                target.addEventListener('transitionend', settle, { once: true });
                setTimeout(settle, 1200);
            }
            if (target.classList.contains('ns-fill')) target.classList.add('is-filled');
            if (target.hasAttribute('data-count')) countUp(target);
        });
    }, { rootMargin: '0px 0px -8% 0px' });

    const reveal = (el, delay = 0) => {
        el.classList.add('ns-reveal');
        if (delay) el.style.setProperty('--reveal-delay', `${delay}ms`);
        seen.observe(el);
    };

    // Each block of a page rises once; a grid's cards rise one after another instead.
    main.querySelectorAll('.ns-wrap > *').forEach((block) => {
        if (block.matches(GRIDS) || block.closest('.ns-reveal, [x-data]:not(#main)') || block.matches('[x-cloak]')) return;
        if (block.querySelector(GRIDS)) return;
        reveal(block);
    });
    main.querySelectorAll(GRIDS).forEach((grid) => {
        [...grid.children].forEach((card, i) => reveal(card, Math.min(i, STAGGER_MAX) * STAGGER_MS));
    });

    main.querySelectorAll('[data-fill]').forEach((el) => { el.classList.add('ns-fill'); seen.observe(el); });
    main.querySelectorAll('[data-count]').forEach((el) => seen.observe(el));
}

/*
 * A form sent back with a missing or wrong answer: take the person straight to the first
 * one and put the cursor in it, so they do not hunt for the red line on a long page.
 */
function goToFirstError() {
    const error = [...document.querySelectorAll('form .ns-field__error')].find((el) => el.offsetParent !== null);
    if (!error) return;
    const field = error.closest('.ns-field, .ns-sport-days, fieldset') ?? error;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    field.scrollIntoView({ block: 'center', behavior: still ? 'auto' : 'smooth' });
    // The first empty answer in that field (a blank box, or a choice with nothing picked), else its first control.
    const controls = [...field.querySelectorAll('input:not([type=hidden]):not([disabled]), select, textarea')].filter((el) => el.offsetParent !== null);
    const empty = controls.find((el) => (el.type === 'radio' || el.type === 'checkbox')
        ? !field.querySelector(`input[name="${CSS.escape(el.name)}"]:checked`)
        : el.value.trim() === '');
    (empty ?? controls[0])?.focus({ preventScroll: true });
}

function onReady() {
    bringToLife();
    typeHints();
    // After Alpine has drawn the repeater rows, so an error under them is in place.
    setTimeout(goToFirstError, 150);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReady);
else onReady();

window.Alpine = Alpine;
Alpine.start();
