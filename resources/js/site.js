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

/*
 * The day (pages/account/daily). `state` is the day's numbers from the server; an amount changes
 * here at once and is saved behind it. Every line is rounded and then summed, as DayLog::total does.
 * Forms marked data-swap (remove, undo, log again, weigh) are sent without a reload, and the
 * page that comes back replaces #day-body, so the open plate and the scroll stay where they are.
 */
const DAY_ARCS = { breakfast: 1, lunch: 0.74, dinner: 0.5, snack: 0.32 };
const DAY_VALUES = {
    energy_kcal: { unit: 'سعرة', colour: 'var(--leaf)' },
    protein_g: { unit: 'غ بروتين', colour: 'var(--pine)' },
    carbohydrate_g: { unit: 'غ كربوهيدرات', colour: 'var(--wheat)' },
    fat_g: { unit: 'غ دهون', colour: 'var(--terracotta)' },
};
const DAY_NAMES = { breakfast: 'فطور', lunch: 'غدا', dinner: 'عشا', snack: 'سناك' };
const SAVE_AFTER_MS = 500;

/** A number that runs to its new value in half a second (at once with reduced motion). */
const counter = () => {
    let frame = 0;

    return (from, to, show) => {
        cancelAnimationFrame(frame);
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
            show(to);
            return;
        }
        const start = performance.now();
        const tick = (time) => {
            const done = Math.min(1, Math.max(0, time - start) / 500);
            show(done === 1 ? to : from + (to - from) * (1 - (1 - done) ** 3));
            if (done < 1) frame = requestAnimationFrame(tick);
        };
        frame = requestAnimationFrame(tick);
    };
};

Alpine.data('day', (sheet, askType, toWeight) => {
    const waiting = new Map(); // line id => timer of an amount not saved yet
    const count = counter();

    return {
        sheet,
        askType,
        open: null, // the plate
        show: 'energy_kcal',
        part: null, // the arc pressed
        state: { needs: null, lines: [] },
        shown: 0, // the number in the middle, counting to middle.value
        busy: false,

        init() {
            this.read(document);
            this.shown = this.middle.value;
            this.$watch('middle.value', (value) => this.countTo(value));
            // "سجّل" from another section.
            if (new URLSearchParams(location.search).get('sheet') === 'add') {
                history.replaceState(null, '', location.pathname);
                this.$nextTick(() => this.add(this.askType));
            }
            if (toWeight) this.$nextTick(() => document.getElementById('weight')?.scrollIntoView({ block: 'center' }));
        },

        read(page) {
            this.state = JSON.parse(page.querySelector('[data-day-state]').textContent);
        },

        format: (n) => Math.round(n).toLocaleString('en-US'),

        line(id) {
            return this.state.lines.find((line) => line.id === id);
        },
        value(id, code) {
            const line = this.line(id);
            return line ? Math.round(line.per[code] * line.amount) : 0;
        },
        total(code, type = null) {
            return this.state.lines.reduce((sum, line) => sum + (type && line.type !== type ? 0 : this.value(line.id, code)), 0);
        },
        get weekRing() {
            const need = this.state.needs?.energy_kcal;
            return `${need ? Math.max(4, Math.min(100, (this.total('energy_kcal') / need) * 100)) : 0} 200`;
        },
        get middle() {
            const { unit } = DAY_VALUES[this.show];
            if (this.part) return { title: DAY_NAMES[this.part], value: this.total(this.show, this.part), unit };
            const left = Math.round(this.state.needs?.[this.show] ?? 0) - this.total(this.show);
            return { title: left >= 0 ? 'باقيلك' : 'زدت', value: Math.abs(left), unit };
        },
        arc(type) {
            const whole = Math.max(this.state.needs?.[this.show] ?? 0, this.total(this.show), 1);
            const share = (t) => (this.total(this.show, t) / whole) * 100;
            const types = Object.keys(DAY_ARCS);
            const before = types.slice(0, types.indexOf(type)).reduce((sum, t) => sum + share(t), 0);
            const own = share(type);
            const faded = this.part && this.part !== type;
            return `stroke: ${DAY_VALUES[this.show].colour}; stroke-dasharray: ${Math.max(0, own - 1)} 200; stroke-dashoffset: ${-before}; opacity: ${own ? (faded ? 0.15 : DAY_ARCS[type]) : 0}`;
        },
        countTo(value) {
            count(this.shown, value, (n) => { this.shown = n; });
        },

        add(type) {
            this.askType = type;
            document.getElementById('add-sheet').showModal();
        },
        // "سجّل" of the sections' bar: the sheet right here, unless this day is too old to log to.
        fromNav(event) {
            if (event.ctrlKey || event.metaKey || ! event.target.closest?.('[data-add]') || ! document.getElementById('add-sheet')) return;
            event.preventDefault();
            this.add(this.open ?? this.askType);
        },

        now(id) {
            const line = this.line(id);
            return line?.steps.find((step) => step.amount === line.amount) ?? { short: '', label: '' };
        },
        next(id, by) {
            const line = this.line(id);
            return line?.steps[line.steps.findIndex((step) => step.amount === line.amount) + by];
        },
        step(id, by) {
            const to = this.next(id, by);
            if (!to) return;
            this.line(id).amount = to.amount;
            clearTimeout(waiting.get(id));
            waiting.set(id, setTimeout(() => this.save(id), SAVE_AFTER_MS));
        },
        async save(id) {
            clearTimeout(waiting.get(id));
            waiting.delete(id);
            const line = this.line(id);
            if (!line) return;
            const body = new FormData();
            body.set('_token', document.querySelector('.ns-day [name=_token]').value);
            body.set('_method', 'PATCH');
            body.set('amount', line.amount);
            const sent = await fetch(line.url, { method: 'POST', body, keepalive: true, headers: { Accept: 'application/json' } }).catch(() => null);
            // Not saved: show what the server has.
            if (!sent?.ok) location.reload();
        },
        flush() {
            return Promise.all([...waiting.keys()].map((id) => this.save(id)));
        },

        async send(event) {
            const form = event.target;
            if (!form.matches('[data-swap]')) return;
            event.preventDefault();
            if (this.busy) return;
            this.busy = true;
            // The pressed button may say what and where (the add sheet's rows).
            const pressed = event.submitter;
            const body = new FormData(form);
            if (pressed?.name) body.set(pressed.name, pressed.value);
            const url = pressed?.hasAttribute('formaction') ? pressed.formAction : form.action;
            await this.flush();
            const answer = await fetch(url, { method: 'POST', body }).catch(() => null);
            const page = answer?.ok ? new DOMParser().parseFromString(await answer.text(), 'text/html') : null;
            const fresh = page?.getElementById('day-body');
            if (!fresh) {
                location.reload();
                return;
            }

            history.replaceState(null, '', answer.url);
            this.read(page);
            document.getElementById('day-body').replaceChildren(...fresh.childNodes);
            document.querySelector('.ns-toasts')?.remove();
            const toasts = page.querySelector('.ns-toasts');
            if (toasts) document.getElementById('main').prepend(toasts);
            this.part = null;
            this.busy = false;
            if (form.id === 'add-form') this.open = body.get('meal_type');
            // The pressed button is gone: keep the keyboard on its plate.
            if (this.open) this.$nextTick(() => document.getElementById(`plate-${this.open}`)?.focus({ preventScroll: true }));
        },
    };
});

/* The search of the day's add sheet: rows from the server as it is typed; a late answer is dropped. */
const FIND_AFTER_MS = 250;

Alpine.data('finder', (url) => {
    let timer = 0;

    return {
        text: '',
        found: '',
        waiting: false,

        find() {
            clearTimeout(timer);
            const text = this.text.trim();
            this.waiting = text !== '';
            if (text) timer = setTimeout(() => this.ask(text), FIND_AFTER_MS);
            else this.found = '';
        },
        async ask(text) {
            const answer = await fetch(`${url}?q=${encodeURIComponent(text)}`).catch(() => null);
            if (answer?.redirected) return location.reload(); // signed out meanwhile
            const html = answer?.ok ? await answer.text() : '<p class="ns-add__none">ما قدرنا ندوّر هلّق. جرّب مرة تانية.</p>';
            if (text !== this.text.trim()) return;
            this.found = html;
            this.waiting = false;
        },
    };
});

/* "تقدّمي": which nutrient the bars show, and which day is under them. */
Alpine.data('progress', (bars, day) => ({ bars, day, show: 'energy_kcal' }));

/*
 * "المطاعم": what is chosen lives in the address. Links marked data-swap-link, the order and the
 * search only swap #food-body for the one the server sends; a meal opens its sheet instead of its page,
 * and logging it stays here, with the server's message and its "تراجع".
 */
Alpine.data('food', () => {
    let timer = 0;
    let asked = 0; // a late answer is dropped

    return {
        busy: false,
        sheet: '',
        opener: null,

        async page(url, options) {
            const answer = await fetch(url, options).catch(() => null);
            if (!answer?.ok) return null;
            return new DOMParser().parseFromString(await answer.text(), 'text/html');
        },
        async swap(url) {
            const mine = ++asked;
            this.busy = true;
            const fresh = (await this.page(url))?.getElementById('food-body');
            if (mine !== asked) return;
            if (!fresh) {
                location.assign(url);
                return;
            }
            const body = document.getElementById('food-body');
            const held = body.contains(document.activeElement) ? document.activeElement : null;
            const key = held?.dataset.swapLink;
            const meals = body.querySelectorAll('.ns-eat__meal').length;
            const scrolled = body.querySelector('.ns-eat__makers')?.scrollLeft;
            history.replaceState(null, '', url);
            body.replaceChildren(...fresh.childNodes);
            const makers = body.querySelector('.ns-eat__makers');
            if (makers && scrolled) makers.scrollLeft = scrolled;
            // The pressed one is gone: keep the keyboard where it was, or on the first new meal.
            const next = key === 'more' ? body.querySelectorAll('.ns-eat__meal')[meals]
                : key ? body.querySelector(`[data-swap-link="${key}"]`) : held?.id ? document.getElementById(held.id) : null;
            next?.focus({ preventScroll: true });
            this.busy = false;
        },
        set(change) {
            const url = new URL(location.href);
            url.searchParams.delete('show');
            for (const [name, value] of Object.entries(change)) {
                if (value) url.searchParams.set(name, value);
                else url.searchParams.delete(name);
            }
            return this.swap(url.href);
        },
        typed() {
            clearTimeout(timer);
            timer = setTimeout(() => this.set({ q: this.$refs.q.value.trim() }), FIND_AFTER_MS);
        },

        choose(event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return;
            const link = event.target.closest('[data-swap-link]');
            const meal = event.target.closest('[data-sheet]');
            if (!link && !meal) return;
            event.preventDefault();
            if (meal) {
                this.openMeal(meal);
                return;
            }
            clearTimeout(timer);
            if (link.dataset.swapLink === 'all') this.$refs.q.value = '';
            this.swap(link.href);
        },
        async openMeal(link) {
            if (this.opener) return;
            this.opener = link;
            link.setAttribute('aria-busy', 'true');
            const answer = await fetch(link.dataset.sheet).catch(() => null);
            link.removeAttribute('aria-busy');
            if (!answer?.ok || answer.redirected) {
                location.assign(link.href);
                return;
            }
            this.sheet = await answer.text();
            this.$nextTick(() => document.getElementById('meal-sheet').showModal());
        },
        closed() {
            this.sheet = '';
            this.opener = null;
        },

        /* "أكلتها" in the sheet, and "تراجع" in the message it leaves. */
        async send(event) {
            const form = event.target;
            if (!form.matches('[data-log], [data-swap]')) {
                // The search and the order, sent by the keyboard: they are applied already.
                if (form.method === 'get' && this.$root.contains(form)) event.preventDefault();
                return;
            }
            event.preventDefault();
            if (this.busy) return;
            this.busy = true;
            const toasts = (await this.page(form.action, { method: 'POST', body: new FormData(form) }))?.querySelector('.ns-toasts');
            if (!toasts) {
                location.reload();
                return;
            }
            document.getElementById('meal-sheet').close();
            document.querySelector('.ns-toasts')?.remove();
            document.getElementById('main').prepend(toasts);
            // The past day it was meant for is done with.
            if (document.querySelector('.ns-eat__day')) await this.swap(location.href);
            this.busy = false;
        },
    };
});

/* A meal's sheet: the amount picked, among those the server judged. */
Alpine.data('amounts', ({ amounts, at, need, eaten }) => ({
    amounts,
    at,
    need,
    eaten,

    format: (n) => Math.round(n).toLocaleString('en-US'),
    get last() {
        return this.amounts.length - 1;
    },
    get now() {
        return this.amounts[this.at];
    },
    /** The largest smaller amount that suits very well, when this one does not. */
    get better() {
        if (this.now.level === null || this.now.level === 4) return null;
        for (let i = this.at - 1; i >= 0; i--) if (this.amounts[i].level === 4) return i;
        return null;
    },
    get left() {
        return this.need - this.eaten - this.now.values.energy_kcal;
    },
    share(kcal) {
        return (kcal / Math.max(this.need, this.eaten + this.now.values.energy_kcal, 1)) * 100;
    },
}));

/*
 * "ملفي": a line opens its question in the dialog, and every form (data-swap) is saved without a
 * reload: the page that comes back replaces #profile-body, with its message and "تراجع". An answer
 * the server refuses stays open with the reason (`problem`).
 */
Alpine.data('profile', () => ({
    busy: false,
    asked: null, // the question in the dialog
    problem: '',

    press(event) {
        const line = event.target.closest('[data-ask]');
        const dialog = document.getElementById('ask');
        if (!line || !dialog || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        this.problem = '';
        this.asked = line.dataset.ask;
        this.$nextTick(() => dialog.showModal());
    },
    async send(event) {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('[data-swap]')) return;
        event.preventDefault();
        if (this.busy) return;
        this.busy = true;
        this.problem = '';
        const from = this.asked ?? (this.$root.contains(form) ? form.querySelector('[name=goal]:checked')?.value : null);
        const answer = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json, text/html' } }).catch(() => null);
        if (answer?.status === 422) {
            this.problem = Object.values((await answer.json()).errors)[0][0];
            this.busy = false;
            return;
        }
        const page = answer?.ok ? new DOMParser().parseFromString(await answer.text(), 'text/html') : null;
        const fresh = page?.getElementById('profile-body');
        if (!fresh) {
            location.reload();
            return;
        }

        const how = document.querySelector('.ns-prof__how')?.open;
        document.getElementById('ask')?.close();
        this.asked = null;
        document.getElementById('profile-body').replaceChildren(...fresh.childNodes);
        if (how) document.querySelector('.ns-prof__how')?.setAttribute('open', '');
        document.querySelector('.ns-toasts')?.remove();
        const toasts = page.querySelector('.ns-toasts');
        if (toasts) document.getElementById('main').prepend(toasts);
        this.busy = false;
        // The pressed button is gone: keep the keyboard on its line, or on the goal.
        this.$nextTick(() => (document.querySelector(`[data-ask="${from}"]`) ?? document.querySelector(`[name=goal][value="${from}"]`))?.focus({ preventScroll: true }));
    },
}));

/* "شو هدفك؟": what each goal makes of the day, from the server; nothing is saved until it is sent. */
Alpine.data('goal', ({ goals, saved, aim }) => {
    const count = counter();

    return {
        goals,
        saved,
        aim, // the weight to head for, or null
        pick: saved,
        shown: goals[saved].kcal,

        init() {
            this.$watch('pick', () => {
                this.aim = this.same ? aim : null;
                count(this.shown, this.day.kcal, (n) => { this.shown = n; });
            });
        },
        format: (n) => Math.round(n).toLocaleString('en-US'),
        get day() {
            return this.goals[this.pick];
        },
        get same() {
            return this.pick === this.saved;
        },
        get change() {
            return this.day.kcal - this.goals[this.saved].kcal;
        },
        get dirty() {
            return !this.same || this.aim !== aim;
        },
        move(by) {
            const { low, high } = this.day.weights;
            this.aim = Math.max(low, Math.min(high, this.aim + by));
        },
        start() {
            this.aim = this.day.weights.first;
            this.$nextTick(() => this.$refs.more.focus());
        },
        clear() {
            this.aim = null;
            this.$nextTick(() => this.$refs.start.focus());
        },
    };
});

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
const GRIDS = '.ns-dishes, .ns-rests, .ns-nutris, .ns-explore__strip, .ns-services__grid, .ns-road__stops, .ns-levels, .ns-method__levels, .ns-partners__benefits';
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

/*
 * A row of cards swiped by hand on a phone, with nothing in it to tab to: while it does run past
 * the screen it takes the focus itself, so the arrow keys move it. Where all of it shows, it is no stop.
 */
function reachSwipeRows() {
    if (!('ResizeObserver' in window)) return;
    const watch = new ResizeObserver((entries) => entries.forEach(({ target }) => {
        if (target.scrollWidth > target.clientWidth + 1) target.setAttribute('tabindex', '0');
        else target.removeAttribute('tabindex');
    }));
    document.querySelectorAll('[data-swipe-row]').forEach((row) => watch.observe(row));
}

function onReady() {
    bringToLife();
    reachSwipeRows();
    typeHints();
    // After Alpine has drawn the repeater rows, so an error under them is in place.
    setTimeout(goToFirstError, 150);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReady);
else onReady();

window.Alpine = Alpine;
Alpine.start();
