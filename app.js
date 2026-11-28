(function () {
  const $ = id => document.getElementById(id);

  const closeAll = () => document.querySelectorAll('.ac-ov').forEach(o => o.classList.remove('show'));
  window.UI = {
    closeAll,
    open(id) {
      const box = $(id);
      box.classList.add('show');
      const first = box.querySelector('input:not([type=hidden]),select,textarea');
      if (first) first.focus();
    },
  };
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAll(); });
  document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', e => { if (!confirm(form.dataset.confirm)) e.preventDefault(); });
  });

  function fill(id, rows, columns, empty) {
    const body = $(id);
    body.innerHTML = '';
    if (!rows.length) {
      if (!empty) return;
      const tr = document.createElement('tr'), td = document.createElement('td');
      td.colSpan = columns; td.className = 'sr-empty'; td.textContent = empty;
      tr.append(td); body.append(tr);
      return;
    }
    rows.forEach(r => {
      const tr = document.createElement('tr');
      r.forEach(v => {
        const td = document.createElement('td');
        if (Array.isArray(v)) { td.textContent = v[0]; td.className = 'status ' + v[1]; } else td.textContent = v;
        tr.append(td);
      });
      body.append(tr);
    });
  }

  let currentCase = null;

  function openStart(el) {
    const d = JSON.parse(el.dataset.start);
    $('sId').value = d.service_id; $('sTask').value = ''; $('sSite').value = '';
    $('sInfo').textContent = d.student + (d.task ? ' - last task: ' + d.task + (d.site ? ' at ' + d.site : '') : '');
    UI.open('ovStart');
  }
  function openHistory(el) {
    const d = JSON.parse(el.dataset.history);
    $('hInfo').textContent = d.student;
    fill('hBody', d.rows.map(r => [r.date, r.task, r.time, r.dur]), 4, '');
    UI.open('ovHist');
  }
  function assignNext(el) {
    const sel = $('aCase'), option = [...sel.options].find(o => o.dataset.stu === el.dataset.assignNext);
    if (!option) { alert('This student has no other open case. Open a new case for them first.'); return; }
    sel.value = option.value;
    UI.open('ovAssign');
  }
  function viewStudent(el) {
    const d = JSON.parse(el.dataset.student);
    $('sName').textContent = d.name;
    $('sId').textContent = d.id;
    $('sEmail').textContent = d.email;
    $('sProgram').textContent = d.program;
    $('sProgram').hidden = !d.program;
    $('sRec').textContent = d.record[0]; $('sRec').className = 'sr-rec status ' + d.record[1];
    $('sOpen').textContent = d.open; $('sTotal').textContent = d.total; $('sHours').textContent = d.hours;
    $('sCasesN').textContent = d.cases.length; $('sSvcN').textContent = d.services.length;
    fill('sCases', d.cases, 4, 'No cases on record.');
    fill('sService', d.services, 5, 'No community service assigned.');
    UI.open('ovStudent');
  }
  function viewCase(el) {
    const d = currentCase = JSON.parse(el.dataset.view);
    $('vTitle').textContent = d.case_id;
    const rows = [['Student', d.student + ' (' + d.stu_id + ')'], ['Offense', d.offense_type], ['Date filed', d.date_filed], ['Assigned to', d.assigned_to]];
    if (d.category) rows.splice(2, 0, ['Category', d.category]);
    if (d.sanction) rows.push(['Sanction', d.sanction]);
    if (d.description) rows.push(['Details', d.description]);
    const dl = $('vDl');
    dl.innerHTML = '';
    rows.forEach(([k, v]) => {
      const dt = document.createElement('dt'), dd = document.createElement('dd');
      dt.textContent = k; dd.textContent = v;
      dl.append(dt, dd);
    });
    $('vId').value = d.case_id; $('vDid').value = d.case_id; $('vStatus').value = d.status;
    [...$('vStatus').options].forEach(o => {
      const bad = o.value === 'Compliance pending' ? !d.has_service
                : (o.value === 'Open' || o.value === 'Under review') ? d.has_service : false;
      o.disabled = bad && o.value !== d.status;
    });
    UI.open('ovView');
  }
  function showInfo(el) {
    const d = JSON.parse(el.dataset.info);
    $('iName').textContent = d.name;
    const rows = [['Student number', d.id], ['Email', d.email], ['Program', d.program], ['Year level', d.year_level], ['Section', d.section],
                  ['Contact number', d.contact_number], ['Address', d.address], ['Guardian\'s name', d.guardian_name], ['Guardian\'s contact', d.guardian_contact]];
    const dl = $('iDl');
    dl.innerHTML = '';
    rows.forEach(([k, v]) => {
      const dt = document.createElement('dt'), dd = document.createElement('dd');
      dt.textContent = k; dd.textContent = v || 'Not set';
      if (!v) dd.className = 'not-set';
      dl.append(dt, dd);
    });
    UI.open('ovInfo');
  }
  function resetPassword(el) {
    const d = JSON.parse(el.dataset.reset);
    $('rId').value = d.id; $('rPass').value = '';
    $('rInfo').textContent = d.name + ' (' + d.id + ')';
    UI.open('ovReset');
  }
  function editAccount(el) {
    const d = JSON.parse(el.dataset.edit);
    $('eId').value = d.admin_id; $('eFirst').value = d.first_name; $('eLast').value = d.last_name; $('eEmail').value = d.email;
    $('eRole').value = d.role;
    $('eId').form.elements['new_password'].value = '';
    UI.open('ovEdit');
  }

  document.addEventListener('click', e => {
    const t = e.target, hit = s => t.closest(s);
    let el;
    if (hit('[data-close]') || t.classList.contains('ac-ov')) return closeAll();
    if (hit('[data-open-upload]')) return UI.open('ovUpload');
    if (hit('[data-open-assign]')) return UI.open('ovAssign');
    if (hit('[data-open-new]'))    return UI.open('ovNew');
    if (hit('[data-open-email]')) {
      const f = $('emailForm');
      if (f) f.reset();
      return UI.open('ovEmail');
    }
    if (hit('[data-open-password]')) {
      const f = $('pwForm');
      if (f) {
        f.querySelectorAll('[data-toggle]').forEach(b => { if ($(b.dataset.toggle).type === 'text') b.click(); });
        f.reset();
        f.querySelectorAll('input').forEach(i => i.dispatchEvent(new Event('input')));
      }
      return UI.open('ovPassword');
    }
    if ((el = hit('[data-start]')))       return openStart(el);
    if ((el = hit('[data-history]')))     return openHistory(el);
    if ((el = hit('[data-assign-next]'))) return assignNext(el);
    if ((el = hit('[data-student]')))     return viewStudent(el);
    if ((el = hit('[data-view]')))        return viewCase(el);
    if ((el = hit('[data-edit]')))        return editAccount(el);
    if ((el = hit('[data-reset]')))       return resetPassword(el);
    if ((el = hit('[data-info]')))        return showInfo(el);
  });

  const offense = $('nOffense');
  if (offense) {
    const map = JSON.parse(offense.dataset.map), ladders = JSON.parse(offense.dataset.ladders), ord = ['First', 'Second', 'Third'];
    const showLadder = () => {
      const cat = map[offense.value], steps = ladders[cat];
      $('nLadder').textContent = !steps ? '' : cat + ' - ' + (steps.length === 1
        ? steps[0] + '.'
        : steps.map((s, i) => ord[i] + ' offense: ' + s).join('; ') + '.');
    };
    offense.addEventListener('change', showLadder);
    showLadder();
  }
  const statusForm = $('vStatusForm');
  if (statusForm) {
    statusForm.addEventListener('submit', e => {
      if (currentCase && currentCase.has_service && currentCase.status !== 'Resolved' && $('vStatus').value === 'Resolved'
          && !confirm('Resolving this case cancels the student\'s unfinished community service. Continue?')) e.preventDefault();
    });
  }

  const timers = [...document.querySelectorAll('.run-timer')], t0 = Date.now();
  const pad = n => String(n).padStart(2, '0');
  function tick() {
    const passed = Math.floor((Date.now() - t0) / 1000);
    timers.forEach(el => {
      const s = Number(el.dataset.elapsed) + passed;
      if (Number(el.dataset.remaining) - passed <= 0 && !el.dataset.done) {
        el.dataset.done = '1';
        const form = el.parentElement.querySelector('form');
        if (form) form.submit();
      }
      el.textContent = Math.floor(s / 3600) + ':' + pad(Math.floor(s % 3600 / 60)) + ':' + pad(s % 60);
    });
  }
  if (timers.length) { tick(); setInterval(tick, 1000); }

  const pwForm = $('pwForm');
  if (pwForm) {
    const cur = $('pwCur'), nw = $('pwNew'), rep = $('pwRep'), hintNew = $('pwNewHint'), hintRep = $('pwRepHint'), save = $('pwSave');
    const setHint = (el, text, kind) => { el.textContent = text; el.className = 'pw-hint' + (kind ? ' ' + kind : ''); };
    const saveLabel = save.textContent;

    pwForm.querySelectorAll('[data-toggle]').forEach(btn => {
      btn.addEventListener('click', () => {
        const input = $(btn.dataset.toggle), show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Hide' : 'Show';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      });
    });
    function checkRep() {
      if (rep.value === '') { setHint(hintRep, '', ''); rep.setCustomValidity(''); return; }
      const same = rep.value === nw.value;
      setHint(hintRep, same ? 'Passwords match.' : 'Passwords do not match yet.', same ? 'ok' : 'bad');
      rep.setCustomValidity(same ? '' : 'The new passwords do not match.');
    }
    function checkNew() {
      const v = nw.value;
      if (v === '')          setHint(hintNew, 'At least 8 characters.', '');
      else if (v.length < 8) setHint(hintNew, 'Too short: use at least 8 characters.', 'bad');
      else                   setHint(hintNew, 'At least 8 characters.', 'ok');
      const same = v !== '' && v === cur.value;
      nw.setCustomValidity(same ? 'Choose a password that is different from the current one.' : '');
      if (same) setHint(hintNew, 'Choose a password that is different from the current one.', 'bad');
      checkRep();
    }
    nw.addEventListener('input', checkNew);
    cur.addEventListener('input', checkNew);
    rep.addEventListener('input', checkRep);
    pwForm.addEventListener('submit', () => { save.disabled = true; save.textContent = 'Saving...'; });
    window.addEventListener('pageshow', () => { save.disabled = false; save.textContent = saveLabel; });
  }

  const blocked = { digits: /[^0-9]/g, name: /[^\p{L}\p{M} .'’-]/gu };
  document.querySelectorAll('input[data-only]').forEach(input => {
    const clean = () => {
      const bad = blocked[input.dataset.only], value = input.value.replace(bad, '');
      if (value === input.value) return;
      const caret = input.value.slice(0, input.selectionStart).replace(bad, '').length;
      input.value = value;
      input.setSelectionRange(caret, caret);
    };
    input.addEventListener('input', e => { if (!e.isComposing) clean(); });
    input.addEventListener('compositionend', clean);
  });

  const reg = $('register-form');
  if (reg) {
    const password = $('password'), repassword = $('repassword');
    const terms = $('terms-checkbox'), termsHint = $('terms-hint');
    const role = $('role'), adminId = $('admin-id');

    const defaultHints = new Map();
    reg.querySelectorAll('.field').forEach(field => {
      const hint = field.querySelector('.hint');
      if (hint) defaultHints.set(field, hint.textContent);
    });
    const setWarning = (field, msg) => { field.classList.add('mismatch'); field.querySelector('.hint').textContent = msg; };
    const clearWarning = field => { field.classList.remove('mismatch'); field.querySelector('.hint').textContent = defaultHints.get(field) || ''; };

    if (role && adminId) {
      const ids = JSON.parse(adminId.dataset.ids);
      role.addEventListener('change', () => { adminId.value = ids[role.value] || adminId.value; });
    }

    reg.addEventListener('submit', e => {
      let hasError = false;
      reg.querySelectorAll('.field').forEach(field => {
        const input = field.querySelector('input[required], select[required]');
        if (!input) return;
        clearWarning(field);
        if (input.value.trim() === '') { setWarning(field, 'This field is required.'); hasError = true; }
        else if (input.type === 'email' && !input.validity.valid) { setWarning(field, 'Enter a valid email address.'); hasError = true; }
        else if (input === password && input.value.length < 8) { setWarning(field, 'Password must be at least 8 characters.'); hasError = true; }
      });
      if (password.value && repassword.value && password.value !== repassword.value) {
        setWarning($('repassword-field'), 'Passwords do not match.');
        hasError = true;
      }
      if (terms) {
        termsHint.textContent = '';
        if (!terms.checked) {
          termsHint.textContent = 'You must agree to the Terms of Use and Privacy Policy.';
          termsHint.classList.add('hint-error');
          hasError = true;
        }
      }
      if (hasError) e.preventDefault();
    });

    reg.querySelectorAll('.field input, .field select').forEach(input => {
      input.addEventListener('input', () => { if (input.value.trim() !== '') clearWarning(input.closest('.field')); });
    });
    if (terms) terms.addEventListener('change', () => {
      if (terms.checked) { termsHint.textContent = ''; termsHint.classList.remove('hint-error'); }
    });
  }

  document.querySelectorAll('[data-show-form]').forEach(btn => {
    btn.addEventListener('click', () => {
      const student = btn.dataset.showForm === 'student';
      $('form-student').classList.toggle('hidden', !student);
      $('form-admin').classList.toggle('hidden', student);
      $('btn-student').classList.toggle('active', student);
      $('btn-admin').classList.toggle('active', !student);
    });
  });

  const progSel = $('inProgram'), yearSel = $('inYear');
  if (progSel && yearSel) {
    const groups = JSON.parse(progSel.dataset.groups), levels = JSON.parse(progSel.dataset.levels);
    progSel.addEventListener('change', () => {
      const list = levels[groups[progSel.value]] || [], old = yearSel.value;
      yearSel.innerHTML = '';
      [''].concat(list).forEach(l => {
        const o = document.createElement('option');
        o.value = l; o.textContent = l || 'Select year level';
        yearSel.append(o);
      });
      if (list.includes(old)) yearSel.value = old;
    });
  }

  const navBtn = $('navToggle');
  if (navBtn) {
    const setNav = open => {
      document.body.classList.toggle('nav-open', open);
      navBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      navBtn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    };
    navBtn.addEventListener('click', () => setNav(!document.body.classList.contains('nav-open')));
    document.querySelectorAll('[data-close-nav], .sidebar a').forEach(el => el.addEventListener('click', () => setNav(false)));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') setNav(false); });
    window.matchMedia('(min-width: 801px)').addEventListener('change', e => { if (e.matches) setNav(false); });
  }
  document.querySelectorAll('.table-wrap > table').forEach(table => {
    if (table.closest('.ac-modal')) return;
    const heads = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
    table.classList.add('m-cards');
    table.querySelectorAll('tbody tr').forEach(tr => {
      [...tr.children].forEach((td, i) => {
        if (td.tagName !== 'TD' || td.colSpan > 1 || !heads[i]) return;
        td.dataset.label = heads[i];
        const wrap = document.createElement('div');
        wrap.className = 'm-val';
        while (td.firstChild) wrap.appendChild(td.firstChild);
        td.appendChild(wrap);
      });
    });
  });
})();
