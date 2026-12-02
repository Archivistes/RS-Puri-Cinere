// Reload the dashboard as soon as a new report date is picked.
const dateInput = document.getElementById('tanggal-laporan');
if (dateInput) {
    let timer;
    const initial = dateInput.value;
    const submitWhenComplete = () => {
        clearTimeout(timer);
        // Wait briefly so typing a date digit by digit doesn't reload on every keystroke.
        timer = setTimeout(() => {
            const year = Number(dateInput.value.slice(0, 4));
            if (dateInput.value && dateInput.value !== initial && year >= 2000 && dateInput.checkValidity()) {
                dateInput.form.requestSubmit();
            }
        }, 500);
    };
    dateInput.addEventListener('change', submitWhenComplete);
}

// Switching between Pagi and Sore reloads the list straight away.
const shiftSelect = document.getElementById('shift-laporan');
if (shiftSelect) {
    shiftSelect.addEventListener('change', () => shiftSelect.form.requestSubmit());
}

// Report buttons open the poli's doctor form right under its row; pressing again closes it.
// Without JavaScript the link still works: it loads the page with that panel open.
document.querySelectorAll('[data-report-toggle]').forEach(toggle => {
    const panel = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!panel) return;
    toggle.addEventListener('click', event => {
        event.preventDefault();
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', String(open));
        const row = toggle.closest('tr');
        row.classList.toggle('is-open', open);
        slidePanel(panel, open);
        // Glide alongside the panel opening; the scroll room appears as the panel grows.
        if (open) bringRowToTop(row, true);
    });
});

// Bring an opened poli's row to the top. Where the table scrolls inside its card (desktop), that box
// scrolls and the row lands just under the sticky column headings; elsewhere (phones, staff on small
// screens) the page scrolls and the row lands just under the sticky header.
function bringRowToTop(row, animate) {
    const card = row.closest('.report-list');
    const box = row.closest('.table-responsive');
    // The card is size-contained exactly when its table scrolls inside it.
    if (card && box && getComputedStyle(card).contain.includes('size')) {
        const heading = box.querySelector('thead');
        const target = box.scrollTop + row.getBoundingClientRect().top - box.getBoundingClientRect().top
            - (heading ? heading.offsetHeight : 0);
        if (!animate) { box.scrollTop = target; return; }
        const id = box.scrollTween = (box.scrollTween || 0) + 1;
        tweenScroll(() => box.scrollTop, value => { box.scrollTop = value; }, target, () => box.scrollTween !== id);
    } else {
        const header = document.querySelector('.workspace-header');
        const target = row.getBoundingClientRect().top + scrollY - (header ? header.offsetHeight : 0) - 12;
        if (animate) glideTo(target, true); else scrollTo({ top: target, behavior: 'instant' });
    }
}
// Ease-in-out scroll of any box, about 0.5–0.9s depending on distance. `cancelled` stops it early.
function tweenScroll(read, write, target, cancelled) {
    const start = read();
    const distance = target - start;
    if (Math.abs(distance) < 2) return;
    const duration = Math.min(900, 480 + Math.abs(distance) * 0.35);
    const ease = t => t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    const began = performance.now();
    const step = now => {
        if (cancelled()) return;
        const progress = Math.min(1, (now - began) / duration);
        write(start + distance * ease(progress));
        if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}
// A panel opened by the server (after saving) starts in view too.
const openRow = document.querySelector('.report-row.is-open');
if (openRow) requestAnimationFrame(() => bringRowToTop(openRow, false));

// Slide a report panel down to its full height, or up to nothing before hiding it.
function slidePanel(row, open) {
    const box = row.querySelector('.report-panel');
    box.getAnimations().forEach(animation => animation.cancel());
    row.hidden = false;
    const full = { height: box.offsetHeight + 'px', paddingBottom: getComputedStyle(box).paddingBottom, opacity: 1 };
    const shut = { height: '0px', paddingBottom: '0px', opacity: 0 };
    const slide = box.animate(open ? [shut, full] : [full, shut], { duration: 280, easing: 'cubic-bezier(.22, 1, .36, 1)' });
    if (!open) slide.onfinish = () => { row.hidden = true; };
    return slide;
}

// Phone profile menu: the avatar opens it; a tap elsewhere or Escape closes it.
const profileToggle = document.querySelector('.avatar-toggle');
if (profileToggle) {
    const identity = profileToggle.closest('.identity');
    const setOpen = open => {
        identity.classList.toggle('is-open', open);
        profileToggle.setAttribute('aria-expanded', String(open));
    };
    profileToggle.addEventListener('click', () => setOpen(!identity.classList.contains('is-open')));
    document.addEventListener('click', event => { if (!identity.contains(event.target)) setOpen(false); });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && identity.classList.contains('is-open')) { setOpen(false); profileToggle.focus(); }
    });
}

// The header turns frosted only when the page is scrolled and content passes beneath it.
const header = document.querySelector('.workspace-header');
if (header) {
    const frost = () => header.classList.toggle('is-scrolled', scrollY > 4);
    addEventListener('scroll', frost, { passive: true });
    frost();
    // The browser's own scroll restore after a refresh is not an interaction, so it switches without a fade.
    const allowFade = () => header.classList.add('can-fade');
    ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach(type => addEventListener(type, allowFade, { once: true, passive: true }));
}

const numberFormat = new Intl.NumberFormat('id-ID');

// Count numbers up from zero. Overview numbers run on every load (including after a date change);
// recap numbers wait until the recap scrolls into view.
function countUp(elements) {
    if (!elements.length) return;
    const duration = 1100;
    const easeOut = t => 1 - Math.pow(1 - t, 3);
    const targets = [...elements].map(el => ({ el, to: Number(el.dataset.count) || 0 }));
    targets.forEach(({ el }) => { el.textContent = '0'; });
    const start = performance.now();
    const tick = now => {
        // A frame's timestamp can be a touch earlier than `start`; never count below zero.
        const progress = Math.min(1, Math.max(0, (now - start) / duration));
        targets.forEach(({ el, to }) => { el.textContent = numberFormat.format(Math.round(to * easeOut(progress))); });
        if (progress < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
}
countUp([...document.querySelectorAll('[data-count]')].filter(el => !el.closest('.recap')));

// Header links follow the section in view: Overview at the top, Recap once it reaches the upper part of the screen.
const sectionLinks = [...document.querySelectorAll('[data-section-link]')];
if (sectionLinks.length) {
    const sections = sectionLinks.map(link => document.querySelector(link.getAttribute('href')));
    // The same sections are linked from the header and the phone tab bar, so match links by target.
    const targets = [...new Set(sectionLinks.map(link => link.getAttribute('href')))];
    const markCurrent = () => {
        const atBottom = innerHeight + scrollY >= document.documentElement.scrollHeight - 2;
        let current = targets[0];
        targets.forEach(href => {
            const section = document.querySelector(href);
            if (section && (section.getBoundingClientRect().top <= innerHeight * 0.4 || atBottom)) current = href;
        });
        sectionLinks.forEach(link => {
            const active = link.getAttribute('href') === current;
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'true'); else link.removeAttribute('aria-current');
        });
    };
    addEventListener('scroll', markCurrent, { passive: true });
    markCurrent();

    // Glide to the section ourselves: browsers drop CSS smooth scrolling when Windows animations are off.
    sectionLinks.forEach((link, i) => link.addEventListener('click', event => {
        const section = sections[i];
        if (!section) return;
        event.preventDefault();
        const margin = parseFloat(getComputedStyle(section).scrollMarginTop) || 0;
        glideTo(section.getBoundingClientRect().top + scrollY - margin);
        history.replaceState(null, '', link.getAttribute('href'));
    }));
}

let glide = 0;
// `growing`: the page is about to get taller (a panel opening), so don't clamp to today's height.
function glideTo(target, growing = false) {
    const start = scrollY;
    const end = Math.max(0, growing ? target : Math.min(target, document.documentElement.scrollHeight - innerHeight));
    const distance = end - start;
    // Ease-in-out glide: starts gently, picks up speed in the middle, and settles softly into place.
    const duration = Math.min(1500, 850 + Math.abs(distance) * 0.4);
    const ease = t => t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    const began = performance.now();
    const id = ++glide;
    const step = now => {
        if (id !== glide) return; // a newer click took over
        const progress = Math.min(1, (now - began) / duration);
        scrollTo({ top: start + distance * ease(progress), behavior: 'instant' });
        if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}
// Turning the mouse wheel mid-glide hands control straight back.
addEventListener('wheel', () => { glide++; }, { passive: true });
addEventListener('touchstart', () => { glide++; }, { passive: true });

// Weighted wheel scrolling: each wheel step sets where the page should go and the page eases there,
// so it glides and settles instead of jumping. Touch screens keep their own native momentum, and boxes
// that scroll on their own (report table, poli lists) keep normal scrolling until they reach their end.
if (matchMedia('(pointer: fine)').matches) {
    const easing = 0.075;   // share of the remaining distance covered per frame: lower feels heavier
    let target = scrollY;
    let current = scrollY;
    let running = false;
    let lastFrame = 0;
    const maxScroll = () => document.documentElement.scrollHeight - innerHeight;
    const innerScroller = (node, deltaY) => {
        for (let el = node; el instanceof Element && el !== document.documentElement; el = el.parentElement) {
            if (el === document.body) break;
            if (!/(auto|scroll)/.test(getComputedStyle(el).overflowY) || el.scrollHeight <= el.clientHeight + 1) continue;
            if (deltaY > 0 ? el.scrollTop + el.clientHeight < el.scrollHeight - 1 : el.scrollTop > 0) return true;
        }
        return false;
    };
    const step = now => {
        // Someone else moved the page (keyboard, scrollbar drag, a header-link glide): let them have it.
        if (Math.abs(scrollY - Math.round(current)) > 2) { running = false; return; }
        const frames = lastFrame ? Math.min(4, (now - lastFrame) / 16.667) : 1;
        lastFrame = now;
        current += (target - current) * (1 - Math.pow(1 - easing, frames));
        if (Math.abs(target - current) < 0.5) current = target;
        scrollTo({ top: current, behavior: 'instant' });
        if (current !== target) requestAnimationFrame(step); else running = false;
    };
    addEventListener('wheel', event => {
        if (event.ctrlKey || event.defaultPrevented || Math.abs(event.deltaX) > Math.abs(event.deltaY)) return;
        if (innerScroller(event.target, event.deltaY)) return;
        event.preventDefault();
        const unit = event.deltaMode === 1 ? 40 : event.deltaMode === 2 ? innerHeight : 1;
        if (!running) { target = current = scrollY; lastFrame = 0; }
        target = Math.max(0, Math.min(maxScroll(), target + event.deltaY * unit));
        if (!running) { running = true; requestAnimationFrame(step); }
    }, { passive: false });
}

// Recap period: picking Minggu/Bulan/Tahun reloads straight away; Rentang reveals the two dates,
// starting from the period on screen, and reloads once a complete range is chosen.
const recapFilter = document.querySelector('.recap-filter');
if (recapFilter) {
    const rangeFields = recapFilter.querySelector('.range-fields');
    const rangeInputs = [...rangeFields.querySelectorAll('input')];
    recapFilter.querySelectorAll('input[name="rekap"]').forEach(radio => radio.addEventListener('change', () => {
        const custom = radio.value === 'rentang';
        rangeFields.hidden = !custom;
        rangeInputs.forEach(input => { input.disabled = !custom; });
        if (!custom) recapFilter.requestSubmit();
        else rangeInputs[0].focus();
    }));
    let timer;
    rangeInputs.forEach(input => input.addEventListener('change', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const complete = rangeInputs.every(field => field.value && Number(field.value.slice(0, 4)) >= 2000 && field.checkValidity());
            if (complete) recapFilter.requestSubmit();
        }, 500);
    }));
}

// Recap charts animate the first time they come into view rather than while still off screen.
const recap = document.querySelector('.recap');
if (recap) {
    recap.classList.add('is-waiting');
    const reveal = () => {
        recap.classList.replace('is-waiting', 'is-shown');
        countUp(recap.querySelectorAll('[data-count]'));
        document.querySelectorAll('[data-column-chart]').forEach(host => drawColumnChart(host, true));
    };
    new IntersectionObserver((entries, observer) => {
        if (entries.some(entry => entry.isIntersecting)) { observer.disconnect(); reveal(); }
    }, { threshold: 0.15 }).observe(recap);
}

// Stacked columns of patients per day or month: Pagi at the base, Sore on top, a 2px gap between them.
// Drawn at the card's real pixel size so text stays crisp, and redrawn when the card is resized.
const SVG_NS = 'http://www.w3.org/2000/svg';
function svgElement(name, attributes, parent) {
    const node = document.createElementNS(SVG_NS, name);
    for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, value);
    if (parent) parent.append(node);
    return node;
}
// Clean axis steps: 1, 2, 2.5 or 5 times a power of ten.
function niceStep(raw) {
    const power = 10 ** Math.floor(Math.log10(raw || 1));
    return [1, 2, 2.5, 5, 10].map(f => f * power).find(step => step >= raw);
}
// A column rounded 4px at its data end and square on the baseline.
function columnPath(x, y, width, height, rounded) {
    const r = rounded ? Math.min(4, width / 2, height) : 0;
    return `M${x},${y + height}V${y + r}Q${x},${y} ${x + r},${y}H${x + width - r}Q${x + width},${y} ${x + width},${y + r}V${y + height}Z`;
}
function drawColumnChart(host, animate) {
    host.chartData ??= JSON.parse(host.querySelector('script[type="application/json"]').textContent);
    const points = host.chartData.points.map(([tick, title, morning, evening]) => ({ tick, title, morning, evening, total: morning + evening }));
    const width = host.clientWidth;
    const height = host.clientHeight;
    if (!width) return;
    host.drawnWidth = width;
    host.querySelector('svg')?.remove();
    const tooltip = host.querySelector('.chart-tooltip');
    tooltip.hidden = true;

    const peak = Math.max(...points.map(p => p.total), 1);
    const step = niceStep(peak / 4);
    const top = step * Math.ceil(peak / step);
    const tickWidth = numberFormat.format(top).length * 7 + 10;
    const plot = { left: tickWidth, right: width - 4, top: 22, bottom: height - 26 };
    const plotHeight = plot.bottom - plot.top;
    const band = (plot.right - plot.left) / points.length;
    const barWidth = Math.max(3, Math.min(24, band * 0.62));
    const y = value => plot.bottom - value / top * plotHeight;

    const svg = svgElement('svg', { width, height, role: 'img', 'aria-label': 'Grafik pasien terlayani per periode, Pagi dan Sore' });
    const grid = svgElement('g', { class: 'chart-grid' }, svg);
    const axis = svgElement('g', { class: 'chart-axis' }, svg);
    for (let value = 0; value <= top; value += step) {
        svgElement('line', { x1: plot.left, x2: plot.right, y1: Math.round(y(value)) + .5, y2: Math.round(y(value)) + .5 }, grid);
        svgElement('text', { x: plot.left - 8, y: y(value) + 4, 'text-anchor': 'end' }, axis).textContent = numberFormat.format(value);
    }
    // Thin out the date labels so neighbours never collide.
    const labelWidth = Math.max(...points.map(p => p.tick.length)) * 6.5 + 12;
    const every = Math.ceil(points.length / Math.max(1, Math.floor((plot.right - plot.left) / labelWidth)));
    const hover = svgElement('rect', { class: 'chart-hover', y: plot.top - 8, height: plotHeight + 8, width: band, visibility: 'hidden' }, svg);
    const peakIndex = points.findIndex(p => p.total === peak);

    points.forEach((point, i) => {
        const center = plot.left + band * (i + .5);
        const x = center - barWidth / 2;
        if (i % every === 0) {
            svgElement('text', { x: center, y: plot.bottom + 18, 'text-anchor': 'middle' }, axis).textContent = point.tick;
        }
        if (!point.total) return;
        const column = svgElement('g', { class: 'chart-column' + (animate ? ' grow' : '') }, svg);
        if (animate) column.style.animationDelay = Math.round(i * Math.min(30, 500 / points.length)) + 'ms';
        const morningHeight = point.morning / top * plotHeight;
        const eveningHeight = point.evening / top * plotHeight;
        const gap = point.morning && point.evening ? 2 : 0;
        if (point.morning) {
            svgElement('path', { class: 'col-pagi', d: columnPath(x, plot.bottom - morningHeight, barWidth, morningHeight, !point.evening) }, column);
        }
        if (point.evening) {
            const eveningTop = plot.bottom - morningHeight - gap - eveningHeight;
            svgElement('path', { class: 'col-sore', d: columnPath(x, eveningTop, barWidth, eveningHeight, true) }, column);
        }
        // Label only the busiest column; the axis, tooltip and table carry the rest.
        if (i === peakIndex) {
            svgElement('text', { class: 'chart-peak', x: center, y: plot.bottom - morningHeight - gap - eveningHeight - 7, 'text-anchor': 'middle' }, column)
                .textContent = numberFormat.format(point.total);
        }
    });

    // One hit area per period, as wide as its slot, so the pointer never has to land on the column itself.
    points.forEach((point, i) => {
        const hit = svgElement('rect', {
            class: 'chart-hit', x: plot.left + band * i, y: plot.top - 8, width: band, height: plotHeight + 8, tabindex: 0,
            'aria-label': `${point.title}: ${point.total} pasien, Pagi ${point.morning}, Sore ${point.evening}`,
        }, svg);
        const show = () => {
            hover.setAttribute('x', plot.left + band * i);
            hover.setAttribute('visibility', 'visible');
            fillTooltip(tooltip, point);
            tooltip.hidden = false;
            const center = plot.left + band * (i + .5);
            const left = center + 14 + tooltip.offsetWidth > width ? center - 14 - tooltip.offsetWidth : center + 14;
            tooltip.style.transform = `translate(${Math.max(0, left)}px, ${plot.top}px)`;
        };
        const hide = () => { hover.setAttribute('visibility', 'hidden'); tooltip.hidden = true; };
        hit.addEventListener('pointerenter', show);
        hit.addEventListener('focus', show);
        hit.addEventListener('pointerleave', hide);
        hit.addEventListener('blur', hide);
    });
    host.prepend(svg);

    if (!host.resizeWatch) {
        host.resizeWatch = new ResizeObserver(() => {
            if (host.clientWidth !== host.drawnWidth) drawColumnChart(host, false);
        });
        host.resizeWatch.observe(host);
    }
}
// Value first, then the series keyed with a short line in its colour. Built with textContent only.
function fillTooltip(tooltip, point) {
    tooltip.replaceChildren();
    const add = (parent, tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        parent.append(node);
        return node;
    };
    add(tooltip, 'div', 'tip-title', point.title);
    [['morning', 'Pagi', point.morning], ['evening', 'Sore', point.evening]].forEach(([key, name, value]) => {
        const row = add(tooltip, 'div', 'tip-row');
        add(row, 'span', 'tip-key ' + key);
        add(row, 'span', '', name);
        add(row, 'strong', '', numberFormat.format(value));
    });
    const total = add(tooltip, 'div', 'tip-row tip-total');
    add(total, 'span', '', 'Total');
    add(total, 'strong', '', numberFormat.format(point.total));
}
