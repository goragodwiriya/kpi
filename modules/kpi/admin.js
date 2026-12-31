/**
 * modules/kpi/admin.js — route ของโมดูล kpi + glue เฉพาะส่วนที่ manager ทำแทนไม่ได้
 *
 *   initKpiEdit   สลับช่องตามวิธีให้คะแนน และตัวอย่างคะแนน (คิดที่เซิร์ฟเวอร์)
 *   initKpiItem   เติมค่าเดิมของงวดที่เลือกลงฟอร์มส่งผล
 *   formatKpi...  เซลล์ของตาราง
 *
 * โครงหน้าและการผูกข้อมูลอยู่ใน templates/kpi/*.html
 */
EventManager.on('router:initialized', () => {
  [
    ['/kpi', 'home', '{LNG_My KPI work}'],
    ['/kpi-review', 'review', '{LNG_Review results}'],
    ['/kpi-cards', 'cards', '{LNG_All KPIs}'],
    ['/kpi-card', 'card', 'KPI', '/kpi-cards'],
    ['/kpi-edit', 'edit', 'KPI', '/kpi-cards'],
    ['/kpi-item', 'item', 'KPI', '/kpi-cards'],
    ['/kpi-tree', 'tree', '{LNG_Goal map}'],
    ['/kpi-survey', 'survey', '{LNG_360 reviews}'],
    ['/kpi-raters', 'raters', '{LNG_360 reviews}', '/kpi-survey'],
    ['/kpi-rate', 'rate', '{LNG_360 reviews}', '/kpi-survey'],
    ['/kpi-result', 'result', '{LNG_My result}'],
    ['/kpi-report', 'report', '{LNG_Report} KPI'],
    ['/kpi-delegate', 'delegate', '{LNG_My stand-in}'],
    ['/kpi-cycles', 'cycles', '{LNG_Cycles and scoring rules}'],
    ['/kpi-cycle', 'cycle', '{LNG_Cycles and scoring rules}', '/kpi-cycles'],
    ['/kpi-units', 'units', '{LNG_Units and heads}'],
    ['/kpi-people', 'people', '{LNG_People}'],
    ['/kpi-competencies', 'competencies', '{LNG_Competencies}'],
    ['/kpi-library', 'library', '{LNG_KPI library}']
  ].forEach(([path, template, title, menuPath]) => {
    RouterManager.register(path, {template: 'kpi/' + template + '.html', title, requireAuth: true, ...(menuPath ? {menuPath} : {})});
  });
});

(function() {
  /** ตัวเลือกรอบ/หน่วยงาน/คนบนหัวหน้า — เปลี่ยนแล้วโหลดหน้าเดิมด้วยค่าใหม่ */
  document.addEventListener('change', (event) => {
    const field = event.target.closest && event.target.closest('[data-kpi-param]');
    if (!field) return;
    const query = new URLSearchParams(window.location.search);
    if (field.value === '') {
      query.delete(field.dataset.kpiParam);
    } else {
      query.set(field.dataset.kpiParam, field.value);
    }
    const text = query.toString();
    RouterManager.navigate(window.location.pathname.replace(/^.*\//, '/') + (text ? '?' + text : ''));
  });

  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  };
  const number = (value, digits) => Number(value).toLocaleString(undefined, digits ? {minimumFractionDigits: digits, maximumFractionDigits: digits} : {maximumFractionDigits: 2});
  const tone = (score) => (score >= 90 ? 'good' : (score >= 70 ? 'watch' : 'low'));

  window.formatKpiText = function(cell, value) {
    cell.textContent = value == null ? '' : String(value);
    cell.setAttribute('translate', 'no');
  };

  /** เซลล์ของรายงาน ชนิดมาจากคลาสของคอลัมน์ kpi-col-<ชนิด> */
  window.formatKpiCell = function(cell, value, row) {
    const type = (cell.className.match(/kpi-col-(\w+)/) || [])[1] || 'text';
    cell.textContent = '';
    cell.setAttribute('translate', 'no');
    if (row.is_total) cell.classList.add('kpi-total');
    if (value == null || value === '') return;
    if (type === 'score') {
      cell.appendChild(el('b', 'kpi-score ' + tone(value), number(value, 2)));
    } else if (type === 'number') {
      cell.textContent = number(value);
    } else if (type === 'percent') {
      cell.textContent = number(value) + '%';
    } else if (type === 'date') {
      cell.textContent = Utils.date && Utils.date.format ? Utils.date.format(value, 'D MMM YYYY') : value;
    } else if (row.url && value === row.first) {
      const link = el('a', '', value);
      link.href = row.url;
      cell.appendChild(link);
    } else {
      cell.textContent = value;
    }
  };

  /** ข้อมูลที่ data-on-load ได้รับ อาจห่อด้วย data */
  const payload = (context) => (context && context.data && !Array.isArray(context.data) ? context.data : context || {});

  window.initKpiEdit = function(form, context) {
    const data = payload(context);
    const $ = (selector) => form.querySelector(selector);
    const mode = $('[name="mode"]');
    const list = $('#kpi_preview');
    if (!mode || !list) return;
    const note = $('#kpi_preview_text');
    const targets = $('#kpi_targets');
    let timer = null;
    let request = 0;

    const draw = (result) => {
      list.textContent = '';
      note.textContent = result.message || '';
      (result.rows || []).forEach((row) => {
        const item = el('li');
        const line = el('span');
        const bar = el('span', 'kpi-bar');
        const fill = el('i', row.tone);
        fill.style.width = row.width + '%';
        bar.appendChild(fill);
        line.appendChild(el('span', '', row.value));
        line.appendChild(bar);
        line.appendChild(el('b', 'kpi-score ' + row.tone, row.score == null ? '-' : number(row.score, 2)));
        item.appendChild(line);
        list.appendChild(item);
      });
    };
    const preview = async () => {
      const mine = ++request;
      const body = new FormData();
      ['cycle', 'mode', 'target', 'worst', 'low', 'high', 'levels', 'scores', 'unit_name', 'agg', 'freq', 'try'].forEach((name) => {
        const field = $('[name="' + name + '"]');
        if (field) body.append(name, field.value);
      });
      body.append('smooth', $('[name="smooth"]').checked ? '1' : '0');
      body.append('ratio', $('[name="ratio"]').checked ? '1' : '0');
      try {
        const res = await ApiService.post('api/kpi/edit/preview', body);
        if (mine === request) draw((res && res.data && res.data.data) || (res && res.data) || {});
      } catch (e) {
        if (mine === request) draw({});
      }
    };
    const refresh = () => {
      form.querySelectorAll('[data-kpi-mode]').forEach((box) => {
        box.hidden = !box.dataset.kpiMode.split(' ').includes(mode.value);
      });
      if (targets) targets.hidden = !$('[name="use_targets"]').checked;
      clearTimeout(timer);
      timer = setTimeout(preview, 250);
    };
    const onChange = (event) => {
      const field = event.target;
      if (event.type === 'change' && field.name === 'measure' && field.value !== '') {
        // เลือกจากคลัง = เปิดฟอร์มใหม่ที่เติมค่าจากคลังไว้แล้ว
        const query = new URLSearchParams(window.location.search);
        query.set('measure', field.value);
        RouterManager.navigate('/kpi-edit?' + query.toString());
        return;
      }
      refresh();
    };
    form.addEventListener('input', onChange);
    form.addEventListener('change', onChange);
    if (data.use_targets || data.locked_shape) {
      form.querySelector('.kpi-more').open = true;
    }
    refresh();
    return () => {
      clearTimeout(timer);
      form.removeEventListener('input', onChange);
      form.removeEventListener('change', onChange);
    };
  };

  window.initKpiItem = function(element, context) {
    const data = payload(context);
    const form = element.querySelector('#kpi_send');
    if (!form || !data.can_send) return;
    const period = form.querySelector('[name="period"]');
    const fill = () => {
      const old = (data.values || {})[period.value] || {};
      ['value', 'num', 'den', 'note'].forEach((name) => {
        const field = form.querySelector('[name="' + name + '"]');
        if (field) field.value = old[name] === undefined ? '' : old[name];
      });
    };
    period.addEventListener('change', fill);
    fill();
    return () => period.removeEventListener('change', fill);
  };
})();
