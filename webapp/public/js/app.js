'use strict';
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

$$('[data-menu]').forEach(b => b.addEventListener('click', () => {
  b.setAttribute('aria-expanded', document.getElementById('nav').classList.toggle('open'));
}));
$$('[data-submit]').forEach(s => s.addEventListener('change', () => s.form.requestSubmit()));

// Fields that only apply to one answer elsewhere in the form. Hidden ones are disabled, then cleared by the server.
$$('[data-when]').forEach(box => {
  const [name, wanted] = box.dataset.when.split('=');
  const source = box.closest('form').elements[name];
  const input = box.querySelector('input,select,textarea');
  const blank = Object.assign(document.createElement('input'), { type: 'hidden', name: input.name });
  const sync = () => {
    const on = source.value === wanted;
    box.hidden = !on;
    box.style.display = on ? '' : 'none';
    input.disabled = !on;
    on ? blank.remove() : box.append(blank);
  };
  source.addEventListener('change', sync);
  sync();
});

let dirty = false;
$$('form[data-dirty]').forEach(f => f.addEventListener('input', () => { dirty = true; }));
addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
document.addEventListener('submit', e => {
  const f = e.target;
  if (f.dataset.confirm && !confirm(f.dataset.confirm)) return e.preventDefault();
  dirty = false;
  // Downloads leave the page in place, so their button must stay usable.
  if (f.method === 'post' && !f.action.endsWith('/export') && e.submitter) {
    setTimeout(() => { e.submitter.setAttribute('aria-busy', 'true'); e.submitter.disabled = true; });
  }
});
addEventListener('pageshow', () => $$('[aria-busy]').forEach(b => { b.removeAttribute('aria-busy'); b.disabled = false; }));

/* Charts */
const css = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
const mk = (tag, attrs, parent, text) => {
  const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
  for (const k in attrs) el.setAttribute(k, attrs[k]);
  if (text !== undefined) el.textContent = text;
  parent.append(el);
  return el;
};
const niceStep = max => {
  const p = 10 ** Math.floor(Math.log10(max / 4 || 1));
  return Math.max(1, [1, 2, 5, 10].map(m => m * p).find(s => max / s <= 5));
};
function tooltip(box) {
  const tip = document.createElement('div');
  tip.className = 'tip'; tip.hidden = true; box.append(tip);
  return {
    show(x, y, text) {
      tip.textContent = text; tip.hidden = false;
      tip.style.left = Math.max(0, Math.min(x + 12, box.clientWidth - tip.offsetWidth)) + 'px';
      tip.style.top = Math.max(0, y - tip.offsetHeight - 10) + 'px';
    },
    hide() { tip.hidden = true; },
  };
}
function frame(box, left) {
  box.replaceChildren();
  const W = box.clientWidth, H = box.clientHeight;
  const svg = mk('svg', { viewBox: `0 0 ${W} ${H}` }, box);
  return { svg, W, H, l: left, r: W - 14, t: 14, b: H - 30, tip: tooltip(box) };
}
const grid = (f, y, label) => {
  mk('line', { x1: f.l, x2: f.r, y1: y, y2: y, stroke: css('--line') }, f.svg);
  mk('text', { x: f.l - 8, y: y + 4, 'text-anchor': 'end' }, f.svg, label);
};
const pointer = (f, move) => {
  f.svg.addEventListener('pointermove', e => move(e.clientX - f.svg.getBoundingClientRect().left));
  f.svg.addEventListener('pointerleave', () => f.tip.hide());
};

const draw = {
  columns(box, data) {
    const f = frame(box, 34), max = Math.max(1, ...data.map(d => d.value)), step = niceStep(max), top = Math.ceil(max / step) * step;
    const y = v => f.b - (v / top) * (f.b - f.t), slot = (f.r - f.l) / data.length, w = Math.min(24, slot - 4);
    for (let v = 0; v <= top; v += step) grid(f, y(v), v);
    const every = slot < 58 ? Math.ceil(58 / slot) : 1;
    data.forEach((d, i) => {
      const x = f.l + slot * i + (slot - w) / 2, h = f.b - y(d.value), r = Math.min(4, h);
      if (h) mk('path', { d: `M${x} ${f.b}v${r - h}q0 ${-r} ${r} ${-r}h${w - 2 * r}q${r} 0 ${r} ${r}v${h - r}z`, fill: css('--s1') }, f.svg);
      if ((data.length - 1 - i) % every === 0) mk('text', { x: x + w / 2, y: f.H - 8, 'text-anchor': 'middle' }, f.svg, d.label);
    });
    pointer(f, px => {
      const i = Math.floor((px - f.l) / slot), d = data[i];
      d ? f.tip.show(f.l + slot * i + slot / 2, y(d.value), `${d.label}\n${d.value} diagnosed`) : f.tip.hide();
    });
  },
  survival(box, groups) {
    const f = frame(box, 46), x = m => f.l + (m / 60) * (f.r - f.l), y = s => f.b - s * (f.b - f.t);
    [0, .25, .5, .75, 1].forEach(s => grid(f, y(s), Math.round(s * 100) + '%'));
    (f.W < 480 ? [0, 12, 24, 36, 60] : [0, 12, 24, 36, 48, 60]).forEach(m => mk('text', { x: x(m), y: f.H - 8, 'text-anchor': m === 60 ? 'end' : 'middle' }, f.svg, m === 60 ? '60 months' : m));
    const at = (g, m) => g.steps.filter(s => s.t <= m).pop().s;
    groups.forEach(g => {
      let d = `M${x(0)} ${y(1)}`;
      g.steps.slice(1).forEach(s => { d += `H${x(s.t)}V${y(s.s)}`; });
      mk('path', { d: d + `H${x(g.until)}`, fill: 'none', stroke: css(g.name === 'Metastatic' ? '--s2' : '--s1'), 'stroke-width': 2, 'stroke-linejoin': 'round' }, f.svg);
    });
    const line = mk('line', { y1: f.t, y2: f.b, stroke: css('--soft'), visibility: 'hidden' }, f.svg);
    pointer(f, px => {
      const m = Math.max(0, Math.min(60, (px - f.l) / (f.r - f.l) * 60));
      line.setAttribute('x1', x(m)); line.setAttribute('x2', x(m)); line.setAttribute('visibility', 'visible');
      f.tip.show(x(m), f.t + 90, `${Math.round(m)} months\n` + groups.map(g => `${g.name}: ${m <= g.until ? Math.round(at(g, m) * 100) + '% alive' : 'too few left'}`).join('\n'));
    });
    f.svg.addEventListener('pointerleave', () => line.setAttribute('visibility', 'hidden'));
  },
  psa(box, { points, marks }) {
    const f = frame(box, 46), xs = [...points, ...marks].map(p => p.x);
    const x0 = Math.min(0, ...xs), x1 = Math.max(6, ...xs), lo = -2, hi = Math.max(1, Math.ceil(Math.log10(Math.max(...points.map(p => p.v)))));
    const x = m => f.l + (m - x0) / (x1 - x0) * (f.r - f.l), y = v => f.b - (Math.log10(Math.max(v, .01)) - lo) / (hi - lo) * (f.b - f.t);
    for (let e = lo; e <= hi; e++) grid(f, y(10 ** e), e < 0 ? (10 ** e).toFixed(-e) : (10 ** e).toLocaleString('en'));
    const step = [3, 6, 12, 24, 36, 60].find(s => (x1 - x0) / s <= Math.max(2, (f.r - f.l) / 70)) || 120;
    for (let m = Math.ceil(x0 / step) * step; m <= x1; m += step) mk('text', { x: x(m), y: f.H - 8, 'text-anchor': 'middle' }, f.svg, m);
    const used = [];
    [...marks].sort((a, b) => a.x - b.x).forEach(t => {
      mk('line', { x1: x(t.x), x2: x(t.x), y1: f.t, y2: f.b, stroke: css('--soft'), 'stroke-width': 1.5, 'stroke-dasharray': '6 4' }, f.svg);
      const end = x(t.x) > f.r - 170, label = mk('text', { x: x(t.x) + (end ? -6 : 6), 'text-anchor': end ? 'end' : 'start' }, f.svg, t.l);
      const w = label.getComputedTextLength(), a = end ? x(t.x) - 6 - w : x(t.x) + 6;
      let row = 0;
      while (used.some(u => u.row === row && a < u.b + 8 && a + w > u.a - 8)) row++;
      used.push({ row, a, b: a + w });
      label.setAttribute('y', f.t + 16 + row * 17);
    });
    mk('path', { d: points.map((p, i) => `${i ? 'L' : 'M'}${x(p.x)} ${y(p.v)}`).join(''), fill: 'none', stroke: css('--s1'), 'stroke-width': 2, 'stroke-linejoin': 'round' }, f.svg);
    const dots = points.map(p => mk('circle', { cx: x(p.x), cy: y(p.v), r: 4.5, fill: css('--s1'), stroke: '#fff', 'stroke-width': 2 }, f.svg));
    pointer(f, px => {
      let i = 0;
      points.forEach((p, j) => { if (Math.abs(x(p.x) - px) < Math.abs(x(points[i].x) - px)) i = j; });
      dots.forEach((d, j) => d.setAttribute('r', j === i ? 7 : 4.5));
      f.tip.show(x(points[i].x), y(points[i].v), `${points[i].v} ng/mL\n${points[i].l}`);
    });
  },
};
$$('[data-chart]').forEach(box => {
  const data = JSON.parse(box.dataset.values);
  let last = 0;
  new ResizeObserver(() => {
    if (box.clientWidth && box.clientWidth !== last) { last = box.clientWidth; draw[box.dataset.chart](box, data); }
  }).observe(box);
});
