/**
 * Modern Mini Calendar Component for EnformaSys
 * Standardized across Cashier, Staff, and Secondary Dashboards.
 * Visually and structurally unified to match the Seminarian (Student) Calendar design:
 * - Pure white floating card with rounded-3xl, border-[#E8C7C5]/50, p-5 sm:p-6, shadow-soft
 * - Single-row minimalist header with font-heading font-extrabold text-[#59443F] and rounded-lg nav buttons
 * - 7-Column single-letter weekday header (S, M, T, W, T, F, S) in text-[#8B7168]
 * - Compact h-9 rounded-xl day cells with #E8C7C5 today pill, #F8EEEE hover/selected, and #D6A6A6 dots
 * - Soft #F8EEEE/60 rounded-xl events drawer with read-only badge and timetable link
 */
class ModernMiniCalendar {
    constructor(containerId, options = {}) {
        this.container = typeof containerId === 'string' ? document.getElementById(containerId) : containerId;
        if (!this.container) return;

        this.baseUrl = options.baseUrl || 'ajax.php';
        this.readOnly = options.readOnly !== undefined ? Boolean(options.readOnly) : true;
        this.canAdd = options.canAdd !== undefined ? Boolean(options.canAdd) : false;
        this.timetableUrl = options.timetableUrl || 'timetable.php';

        const now = new Date();
        this.currentYear = now.getFullYear();
        this.currentMonth = now.getMonth(); // 0-indexed (0 = Jan, 9 = Oct)
        this.todayDate = now.getDate();
        this.todayMonth = now.getMonth();
        this.todayYear = now.getFullYear();
        this.todayStr = `${this.todayYear}-${String(this.todayMonth + 1).padStart(2, '0')}-${String(this.todayDate).padStart(2, '0')}`;
        this.selectedDateStr = this.todayStr;
        this.currentFilter = 'All';
        this.events = {};

        this.init();
    }

    init() {
        this.renderStructure();
        this.loadEvents();
    }

    renderStructure() {
        const curRet = encodeURIComponent((((window.location.pathname || '').replace(/^\/?(?:capstone\/)?/, '')) || 'index.php') + (window.location.search || ''));
        const ttUrlRet = this.timetableUrl + (this.timetableUrl.includes('?') ? '&' : '?') + 'return_to=' + curRet;
        this.container.innerHTML = `
            <div class="bg-white rounded-3xl border border-[#E8C7C5]/50 p-5 sm:p-6 shadow-soft font-['Inter',sans-serif]">
                <!-- Header: Month Title & Subtle Nav Chevrons (Matches Student Calendar) -->
                <div class="flex flex-wrap items-center justify-between mb-3 gap-2">
                    <h4 class="mc-title font-heading font-extrabold text-sm text-[#59443F] tracking-tight truncate"></h4>
                    <div class="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
                        <button type="button" class="mc-google-cal-btn gcal-action-btn inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-[#59443F] hover:bg-[#462a23] text-white text-[10px] font-bold transition shadow-2xs cursor-pointer" title="Add individual or all monthly events directly to Google Calendar" aria-label="Add All to Google Calendar">
                            <i class="fa-brands fa-google text-[9px]"></i>
                            <span>Add All to Google Calendar</span>
                        </button>
                        <a href="${ttUrlRet}" class="mc-full-timetable-btn inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-[#F8EEEE] hover:bg-[#E8C7C5] text-[#59443F] text-[10px] font-bold transition border border-[#E8C7C5]/60 shadow-2xs" title="Open Full View Timetable">
                            <i class="fa-solid fa-calendar-days text-[10px] text-[#D6A6A6]"></i>
                            <span class="hidden sm:inline">Full View Timetable</span>
                        </a>
                        <button type="button" class="mc-prev-btn w-7 h-7 rounded-lg bg-[#F8EEEE] hover:bg-[#E8C7C5] text-[#59443F] flex items-center justify-center text-xs transition cursor-pointer" aria-label="Previous Month">
                            <i class="fa-solid fa-chevron-left text-[10px]"></i>
                        </button>
                        <button type="button" class="mc-next-btn w-7 h-7 rounded-lg bg-[#F8EEEE] hover:bg-[#E8C7C5] text-[#59443F] flex items-center justify-center text-xs transition cursor-pointer" aria-label="Next Month">
                            <i class="fa-solid fa-chevron-right text-[10px]"></i>
                        </button>
                    </div>
                </div>

                <!-- Category Filter Pills (Soft theme colors) -->
                <div class="flex items-center gap-1 overflow-x-auto text-[10px] font-bold scrollbar-none mb-3 pb-2.5 border-b border-[#E8C7C5]/30">
                    <button type="button" class="mc-filter-pill px-2.5 py-0.5 rounded-full transition active bg-[#E8C7C5] text-[#59443F] border border-[#D6A6A6]/60 cursor-pointer shadow-2xs" data-filter="All">All</button>
                    <button type="button" class="mc-filter-pill px-2.5 py-0.5 rounded-full transition bg-[#F8EEEE] text-[#8B7168] hover:bg-[#E8C7C5] hover:text-[#59443F] border border-[#E8C7C5]/40 cursor-pointer" data-filter="Academic">Academic</button>
                    <button type="button" class="mc-filter-pill px-2.5 py-0.5 rounded-full transition bg-[#F8EEEE] text-[#8B7168] hover:bg-[#E8C7C5] hover:text-[#59443F] border border-[#E8C7C5]/40 cursor-pointer" data-filter="Holidays">Holidays</button>
                    <button type="button" class="mc-filter-pill px-2.5 py-0.5 rounded-full transition bg-[#F8EEEE] text-[#8B7168] hover:bg-[#E8C7C5] hover:text-[#59443F] border border-[#E8C7C5]/40 cursor-pointer" data-filter="Events">Events</button>
                </div>

                <!-- 7-Column Day-of-Week Headers (S, M, T, W, T, F, S) -->
                <div class="grid grid-cols-7 gap-1 text-center mb-2">
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">S</span>
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">M</span>
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">T</span>
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">W</span>
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">T</span>
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">F</span>
                    <span class="text-[10px] font-bold text-[#8B7168] py-1">S</span>
                </div>

                <!-- 7-Column Dates Grid -->
                <div class="mc-grid grid grid-cols-7 gap-1 text-center text-xs"></div>

                <!-- Read-Only Selected Day Event Details Drawer -->
                <div class="mc-details mt-4 pt-3 border-t border-[#E8C7C5]/40 text-xs"></div>
            </div>
        `;

        this.prevBtn = this.container.querySelector('.mc-prev-btn');
        this.nextBtn = this.container.querySelector('.mc-next-btn');
        this.titleEl = this.container.querySelector('.mc-title');
        this.gridEl = this.container.querySelector('.mc-grid');
        this.detailsEl = this.container.querySelector('.mc-details');
        this.googleCalBtn = this.container.querySelector('.mc-google-cal-btn');

        this.prevBtn.addEventListener('click', () => this.changeMonth(-1));
        this.nextBtn.addEventListener('click', () => this.changeMonth(1));
        if (this.googleCalBtn) {
            this.googleCalBtn.addEventListener('click', () => this.openGoogleCalQuickModal());
        }

        this.container.querySelectorAll('.mc-filter-pill').forEach(btn => {
            btn.addEventListener('click', () => {
                const filter = btn.getAttribute('data-filter');
                this.setFilter(filter);
            });
        });
    }

    setFilter(filter) {
        this.currentFilter = filter;
        this.container.querySelectorAll('.mc-filter-pill').forEach(btn => {
            const f = btn.getAttribute('data-filter');
            if (f === filter) {
                btn.className = 'mc-filter-pill px-2.5 py-0.5 rounded-full transition active bg-[#E8C7C5] text-[#59443F] border border-[#D6A6A6]/60 font-bold cursor-pointer shadow-2xs';
            } else {
                btn.className = 'mc-filter-pill px-2.5 py-0.5 rounded-full transition bg-[#F8EEEE] text-[#8B7168] hover:bg-[#E8C7C5] hover:text-[#59443F] border border-[#E8C7C5]/40 font-bold cursor-pointer';
            }
        });
        this.renderGrid();
        this.renderDetails(this.selectedDateStr);
    }

    getFilteredEventsForDate(dateStr) {
        const list = this.events[dateStr] || [];
        if (!this.currentFilter || this.currentFilter === 'All') return list;
        return list.filter(ev => {
            const type = (ev.type || '').toLowerCase();
            const filter = this.currentFilter.toLowerCase();
            if (filter === 'events') {
                return !type.includes('holiday');
            }
            if (filter === 'holidays' || filter === 'holiday') {
                return type.includes('holiday');
            }
            if (filter === 'academic') {
                return type.includes('academic') || type.includes('enrollment') || type.includes('exam');
            }
            return type.includes(filter) || filter.includes(type);
        });
    }

    async loadEvents() {
        const queryMonth = this.currentMonth + 1;
        try {
            const separator = this.baseUrl.includes('?') ? '&' : '?';
            const url = `${this.baseUrl}${separator}action=get_events_for_month&year=${this.currentYear}&month=${queryMonth}`;
            const res = await fetch(url);
            const data = await res.json();
            this.events = {};
            if (data && data.events && Array.isArray(data.events)) {
                data.events.forEach(ev => {
                    if (!this.events[ev.date]) this.events[ev.date] = [];
                    this.events[ev.date].push(ev);
                });
            }
        } catch (e) {
            this.events = {};
        }
        this.renderGrid();
        this.renderDetails(this.selectedDateStr);
    }

    changeMonth(delta) {
        this.currentMonth += delta;
        if (this.currentMonth > 11) {
            this.currentMonth = 0;
            this.currentYear++;
        } else if (this.currentMonth < 0) {
            this.currentMonth = 11;
            this.currentYear--;
        }
        this.loadEvents();
    }

    renderGrid() {
        const monthNames = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];
        this.titleEl.textContent = `${monthNames[this.currentMonth]} ${this.currentYear}`;

        const firstDayIndex = new Date(this.currentYear, this.currentMonth, 1).getDay();
        const totalDays = new Date(this.currentYear, this.currentMonth + 1, 0).getDate();
        const prevMonthTotalDays = new Date(this.currentYear, this.currentMonth, 0).getDate();

        let cellsHtml = '';

        // Previous month trailing padding days
        for (let i = firstDayIndex - 1; i >= 0; i--) {
            const d = prevMonthTotalDays - i;
            cellsHtml += `<div class="h-9 flex flex-col items-center justify-center text-[#8B7168]/30 font-normal rounded-xl select-none text-[11px]">${d}</div>`;
        }

        // Current month active days
        for (let d = 1; d <= totalDays; d++) {
            const dateStr = `${this.currentYear}-${String(this.currentMonth + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
            const isToday = (d === this.todayDate && this.currentMonth === this.todayMonth && this.currentYear === this.todayYear);
            const isSelected = dateStr === this.selectedDateStr;
            const dayEvents = this.getFilteredEventsForDate(dateStr);
            const hasEvents = dayEvents.length > 0;

            let cellClasses = "mc-day-cell h-9 flex flex-col items-center justify-center rounded-xl cursor-pointer transition relative select-none ";
            if (isToday) {
                cellClasses += "bg-[#E8C7C5] text-[#59443F] font-black shadow-xs ring-1 ring-[#D6A6A6] ";
            } else if (isSelected) {
                cellClasses += "bg-[#F8EEEE] text-[#59443F] font-bold border border-[#E8C7C5] ";
            } else {
                cellClasses += "text-[#59443F] hover:bg-[#F8EEEE] font-semibold ";
            }

            // Indicator dots matching Student Calendar
            let dotsHtml = '';
            if (hasEvents) {
                dotsHtml = dayEvents.slice(0, 3).map(() => 
                    `<span class="w-1 h-1 rounded-full ${isToday ? 'bg-[#59443F]' : 'bg-[#D6A6A6]'} inline-block"></span>`
                ).join('');
            }

            const hoverTooltip = hasEvents 
                ? dayEvents.map(e => e.event + (e.time ? ' (' + e.time + ')' : '')).join(', ') 
                : dateStr;

            cellsHtml += `
                <div class="${cellClasses}" data-date="${dateStr}" title="${this.escapeHtml(hoverTooltip)}">
                    <span class="text-xs leading-none">${d}</span>
                    <div class="h-1.5 flex items-center justify-center gap-0.5 mt-0.5">${dotsHtml}</div>
                </div>
            `;
        }

        // Next month trailing days to complete 7-col row
        const totalRendered = firstDayIndex + totalDays;
        const remaining = (7 - (totalRendered % 7)) % 7;
        for (let i = 1; i <= remaining; i++) {
            cellsHtml += `<div class="h-9 flex flex-col items-center justify-center text-[#8B7168]/30 font-normal rounded-xl select-none text-[11px]">${i}</div>`;
        }

        this.gridEl.innerHTML = cellsHtml;

        // Attach click handlers
        this.gridEl.querySelectorAll('.mc-day-cell').forEach(cell => {
            cell.addEventListener('click', () => {
                const clickedDate = cell.getAttribute('data-date');
                this.selectedDateStr = clickedDate;
                this.renderGrid();
                this.renderDetails(clickedDate);
            });
        });
    }

    renderDetails(dateStr) {
        if (!this.detailsEl) return;
        const dayEvents = this.getFilteredEventsForDate(dateStr);
        const dateObj = new Date(dateStr + 'T00:00:00');
        const formattedDate = !isNaN(dateObj.getTime())
            ? dateObj.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' })
            : dateStr;

        if (dayEvents.length === 0) {
            this.detailsEl.innerHTML = `
                <div class="flex items-center justify-between mb-2">
                    <span class="font-bold text-[#59443F] text-[11px] uppercase tracking-wider">${formattedDate} Events</span>
                    <span class="text-[9px] font-semibold text-[#8B7168] bg-[#F8EEEE] px-2 py-0.5 rounded border border-[#E8C7C5]/40 flex items-center gap-1">
                        ${this.readOnly ? '<i class="fa-solid fa-lock text-[8px] text-[#8B7168]"></i> Read-Only' : '0 Events'}
                    </span>
                </div>
                <div class="p-2.5 rounded-xl bg-[#F8EEEE]/50 border border-[#E8C7C5]/30 text-center text-[#8B7168] text-[11px] italic">
                    No scheduled timetable items for this day.
                </div>
            `;
            return;
        }

        let eventsHtml = dayEvents.map(ev => {
            let timeStr = ev.time ? ev.time.substring(0, 5) : 'All Day';
            return `
                <div class="p-2.5 rounded-xl bg-[#F8EEEE]/60 border border-[#E8C7C5]/40 hover:bg-[#F8EEEE] transition">
                    <div class="flex items-center justify-between gap-1 mb-1">
                        <span class="font-bold text-xs text-[#59443F] truncate">${this.escapeHtml(ev.event)}</span>
                        ${ev.type ? `
                            <span class="text-[9px] font-black px-1.5 py-0.2 rounded bg-white text-[#59443F] border border-[#E8C7C5]/50 shrink-0">
                                ${this.escapeHtml(ev.type)}
                            </span>
                        ` : ''}
                    </div>
                    <div class="flex items-center justify-between gap-2 text-[10px] text-[#8B7168]">
                        <span class="flex items-center gap-1">
                            <i class="fa-regular fa-clock text-[9px] text-[#D6A6A6]"></i>
                            ${this.escapeHtml(timeStr)}
                        </span>
                        <a href="${this.escapeHtml(this.buildGoogleCalUrl(ev))}" target="_blank" rel="noopener noreferrer" class="gcal-action-btn inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-white text-[#59443F] border border-[#E8C7C5]/60 text-[10px] font-bold no-underline shrink-0" title="Add this event to Google Calendar">
                            <i class="fa-brands fa-google text-[9px]"></i>
                            <span>Add</span>
                        </a>
                    </div>
                </div>
            `;
        }).join('');

        const curRetDetail = encodeURIComponent((((window.location.pathname || '').replace(/^\/?(?:capstone\/)?/, '')) || 'index.php') + (window.location.search || ''));
        const headerActions = (!this.readOnly && this.canAdd)
            ? `<a href="${this.timetableUrl}?prefill_date=${dateStr}&return_to=${curRetDetail}" class="text-[10px] font-bold text-[#59443F] hover:text-[#8B7168]"><i class="fa-solid fa-plus text-[9px] text-[#D6A6A6] mr-1"></i>Add</a>`
            : `<span class="text-[9px] font-semibold text-[#8B7168] bg-[#F8EEEE] px-2 py-0.5 rounded border border-[#E8C7C5]/40 flex items-center gap-1"><i class="fa-solid fa-calendar-check text-[8px] text-[#D6A6A6]"></i> ${dayEvents.length} Item${dayEvents.length > 1 ? 's' : ''}</span>`;

        this.detailsEl.innerHTML = `
            <div class="flex items-center justify-between mb-2">
                <span class="font-bold text-[#59443F] text-[11px] uppercase tracking-wider">${formattedDate} Events</span>
                ${headerActions}
            </div>
            <div class="max-h-48 overflow-y-auto space-y-1.5 pr-1">
                ${eventsHtml}
            </div>
        `;
    }

    escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    buildGoogleCalUrl(ev) {
        const rawDate = String(ev.date || '').replace(/[^0-9]/g, '');
        const compactDate = rawDate.length === 8 ? rawDate : '';
        const normTime = (t) => {
            const m = String(t || '').trim().match(/^(\d{2}):(\d{2})/);
            return m ? (m[1] + m[2] + '00') : '';
        };
        const st = normTime(ev.time);
        let en = normTime(ev.end_time);
        let datesParam = '';
        if (compactDate) {
            if (st && st !== '000000') {
                if (!en || en <= st) {
                    const hh = parseInt(st.slice(0, 2), 10);
                    en = String(Math.min(23, hh + 1)).padStart(2, '0') + st.slice(2, 4) + '00';
                }
                datesParam = `${compactDate}T${st}/${compactDate}T${en}`;
            } else {
                const y = parseInt(compactDate.slice(0, 4), 10);
                const mo = parseInt(compactDate.slice(4, 6), 10) - 1;
                const da = parseInt(compactDate.slice(6, 8), 10);
                const nextDay = new Date(y, mo, da + 1);
                const nextStr = nextDay.getFullYear()
                    + String(nextDay.getMonth() + 1).padStart(2, '0')
                    + String(nextDay.getDate()).padStart(2, '0');
                datesParam = `${compactDate}/${nextStr}`;
            }
        }
        const detParts = [];
        if (ev.type) detParts.push('Category: ' + ev.type);
        if (ev.note) detParts.push(ev.note);
        detParts.push('EnformaSys Seminary Portal');
        const titleSafe = String(ev.event || 'Seminary Event').trim().slice(0, 140);
        const locSafe = String(ev.location || '').trim().slice(0, 100);
        const makeUrl = (det) => {
            const p = ['action=TEMPLATE', 'text=' + encodeURIComponent(titleSafe)];
            if (datesParam) p.push('dates=' + datesParam);
            if (det) p.push('details=' + encodeURIComponent(det));
            if (locSafe) p.push('location=' + encodeURIComponent(locSafe));
            p.push('ctz=' + encodeURIComponent('Asia/Manila'));
            return 'https://calendar.google.com/calendar/render?' + p.join('&');
        };
        let url = makeUrl(detParts.join('\n').slice(0, 420));
        if (url.length > 1450) url = makeUrl(detParts.join('\n').slice(0, 140));
        if (url.length > 1450) url = makeUrl('');
        return url;
    }

    openGoogleCalQuickModal() {
        const old = document.getElementById('mcGoogleCalQuickModal');
        if (old) old.remove();
        const allEvents = [];
        Object.keys(this.events || {}).sort().forEach((dk) => {
            (this.events[dk] || []).forEach((ev) => allEvents.push(ev));
        });
        const listHtml = allEvents.length === 0
            ? `<div class="p-5 text-center rounded-2xl bg-[#F8EEEE]/50 border border-[#E8C7C5]/40 text-xs text-[#8B7168] font-semibold">No seminary events scheduled for this month.</div>`
            : allEvents.map((ev) => {
                const tLabel = ev.time ? ev.time.substring(0, 5) : 'All Day';
                const locLabel = ev.location ? ` · ${this.escapeHtml(ev.location)}` : '';
                return `
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-3 rounded-2xl bg-[#F8EEEE]/45 border border-[#E8C7C5]/50">
                        <div class="min-w-0">
                            <div class="text-xs font-extrabold text-[#59443F] truncate">${this.escapeHtml(ev.event)}</div>
                            <div class="text-[11px] font-medium text-[#8B7168] truncate">${this.escapeHtml(ev.date)} · ${this.escapeHtml(tLabel)}${locLabel}</div>
                        </div>
                        <a href="${this.escapeHtml(this.buildGoogleCalUrl(ev))}" target="_blank" rel="noopener noreferrer" class="mc-gcal-item-link btn-seminary-primary px-3 py-1.5 rounded-xl text-[11px] font-bold shrink-0 inline-flex items-center justify-center gap-1.5 no-underline">
                            <i class="fa-brands fa-google text-[10px]"></i>
                            <span>Add Event</span>
                        </a>
                    </div>
                `;
            }).join('');

        const wrap = document.createElement('div');
        wrap.id = 'mcGoogleCalQuickModal';
        wrap.setAttribute('data-global-modal', '1');
        wrap.className = 'fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs';
        wrap.innerHTML = `
            <div class="relative w-full max-w-lg max-h-[85vh] overflow-hidden bg-white rounded-2xl border border-[#E8C7C5] shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-5 py-4 border-b border-[#E8C7C5]/40">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-[#F8EEEE] text-[#59443F] flex items-center justify-center border border-[#E8C7C5]/60"><i class="fa-brands fa-google text-xs"></i></span>
                        <div>
                            <h3 class="font-heading font-extrabold text-sm text-[#59443F]">Add Events to Google Calendar</h3>
                            <p class="text-[11px] text-[#8B7168]">Pick an event for 1-tap add or open all listed events at once</p>
                        </div>
                    </div>
                    <button type="button" class="mc-gcq-close w-7 h-7 rounded-full bg-[#F8EEEE] text-[#59443F] flex items-center justify-center cursor-pointer" aria-label="Close"><i class="fa-solid fa-xmark text-xs"></i></button>
                </div>
                <div class="p-4 overflow-y-auto space-y-2 flex-1">
                    ${listHtml}
                    <div class="mc-gcq-popup-hint hidden p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-900"></div>
                </div>
                <div class="px-5 py-3 border-t border-[#E8C7C5]/40 bg-[#F8EEEE]/40 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="mc-gcq-open-all inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#59443F] text-white text-xs font-bold cursor-pointer border-0" ${allEvents.length === 0 ? 'disabled' : ''} title="Allow pop-ups if prompted so all Google Calendar tabs can open">
                        <i class="fa-brands fa-google text-[10px]"></i>
                        <span>Open All in Google Calendar (${allEvents.length})</span>
                    </button>
                    <button type="button" class="mc-gcq-close px-3.5 py-1.5 rounded-xl bg-white border border-[#E8C7C5]/70 text-xs font-bold text-[#59443F] cursor-pointer">Close</button>
                </div>
            </div>
        `;
        document.body.appendChild(wrap);
        const openAllBtn = wrap.querySelector('.mc-gcq-open-all');
        const popupHint = wrap.querySelector('.mc-gcq-popup-hint');
        if (openAllBtn) {
            openAllBtn.addEventListener('click', () => {
                const urls = Array.from(wrap.querySelectorAll('.mc-gcal-item-link')).map((a) => a.href);
                if (typeof window.enformasysOpenAllGoogleCal === 'function') {
                    window.enformasysOpenAllGoogleCal(urls, popupHint);
                }
            });
        }
        wrap.querySelectorAll('.mc-gcq-close').forEach((b) => b.addEventListener('click', () => wrap.remove()));
        wrap.addEventListener('click', (e) => { if (e.target === wrap) wrap.remove(); });
    }
}

if (typeof window !== 'undefined') {
    window.ModernMiniCalendar = ModernMiniCalendar;
}
