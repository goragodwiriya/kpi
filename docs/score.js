// Same formulas as modules/kpi/models/score.php (cap = 100, full cycle)
{
  const $ = id => document.getElementById(id);
  const clamp = n => Math.max(0, Math.min(100, n));
  const levels = [[60, 20], [70, 40], [80, 60], [90, 80], [100, 100]];
  const modes = [
    {label: 'ยิ่งมากยิ่งดี', name: 'ลูกค้าใหม่', rule: 'เป้า 120 ราย คะแนน = ผล ÷ เป้า × 100', unit: 'ราย', max: 150, step: 1, value: 105, score: v => v / 120 * 100},
    {label: 'ยิ่งน้อยยิ่งดี', name: 'เวลาตอบลูกค้าครั้งแรก', rule: 'ไม่เกิน 2 ชั่วโมงได้ 100 คะแนน ถึง 8 ชั่วโมงได้ 0 ระหว่างนั้นลดตามสัดส่วน', unit: 'ชั่วโมง', max: 10, step: 0.1, value: 3.2, score: v => (8 - v) / (8 - 2) * 100},
    {label: 'อยู่ในช่วง', name: 'อุณหภูมิห้องเก็บยา', rule: 'อยู่ระหว่าง 20 ถึง 25 องศาเซลเซียสได้ 100 คะแนน นอกช่วงได้ 0', unit: 'องศาเซลเซียส', min: 10, max: 35, step: 0.5, value: 23, score: v => v >= 20 && v <= 25 ? 100 : 0},
    {label: 'ให้คะแนนตามระดับ', name: 'ส่งของตรงเวลา', rule: '60% ได้ 20 คะแนน, 70% ได้ 40, 80% ได้ 60, 90% ได้ 80 และ 100% ได้ 100', unit: '%', max: 100, step: 1, value: 86, score: v => levels.reduce((s, [from, pts]) => v >= from ? pts : s, 0)},
    {label: 'ทำเสร็จตามขั้น', name: 'ความสำเร็จของโครงการ', rule: 'แผนมี 5 ขั้น คะแนน = ขั้นที่เสร็จ ÷ 5 × 100', unit: 'ขั้น', max: 5, step: 1, value: 3, score: v => v / 5 * 100}
  ];
  let mode = modes[0];
  const draw = () => {
    const v = Number($('val').value);
    const s = clamp(mode.score(v));
    $('shown').textContent = v + ' ' + mode.unit;
    $('val').setAttribute('aria-valuetext', v + ' ' + mode.unit);
    $('pts').textContent = s.toFixed(2);
    $('fill').style.width = s + '%';
    $('fill').style.background = s >= 90 ? '#10b981' : s >= 70 ? '#f59e0b' : '#ef4444';
  };
  const buttons = modes.map(m => {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = m.label;
    b.onclick = () => pick(m);
    $('modes').append(b);
    return b;
  });
  const pick = m => {
    mode = m;
    buttons.forEach((b, i) => b.setAttribute('aria-pressed', modes[i] === m));
    $('name').textContent = m.name;
    $('rule').textContent = m.rule;
    Object.assign($('val'), {min: m.min || 0, max: m.max, step: m.step});
    $('val').value = m.value;
    draw();
  };
  $('val').oninput = draw;
  pick(mode);
}
