/* LWT Inschrijving – formulier (geen build, geen afhankelijkheden). */
(function () {
	'use strict';

	var cfg = window.LWTI || {};
	var app = document.getElementById('lwti-app');
	if (!app) return;

	var D = null;          // gegevens van de server
	var S = { persons: [], consent: false, showErrors: false, sending: false, done: null, message: '', nextId: 1 };
	var ui = {};           // vaste DOM-onderdelen

	var FIELDS = {
		hoofd: [
			{ title: 'Persoonsgegevens', fields: [['aanspreek', 2], ['voornaam', 5], ['naam', 5], ['geslacht', 3], ['gebdatum', 3], ['gebopla', 6], ['rrn', 5], ['burgstaat', 7]] },
			{ title: 'Adres', note: 'geldt voor het hele gezin', fields: [['adres', 6], ['postcode', 2], ['plaats', 4]] },
			{ title: 'Contact', fields: [['gsm', 4], ['telefoon', 4], ['email', 4]] },
			{ title: 'Fietsen', fields: [['rijdend', 4], ['ploeg', 8]] },
			{ title: 'Contact bij ongeval (ICE)', fields: [['ice_naam', 6], ['ice_tel', 6]] }
		],
		gezin: [
			{ title: 'Persoonsgegevens', fields: [['voornaam', 4], ['naam', 4], ['geslacht', 4], ['gebdatum', 4], ['gebopla', 8], ['rrn', 6], ['burgstaat', 6]] },
			{ title: 'Fietsen en contact', fields: [['rijdend', 4], ['ploeg', 8], ['gsm', 4], ['email', 8]] }
		]
	};
	var TYPE = { aanspreek: 'select', ploeg: 'select', burgstaat: 'select', geslacht: 'seg', rijdend: 'seg' };
	var REQ_ALL = ['voornaam', 'naam', 'geslacht', 'gebdatum', 'gebopla', 'burgstaat', 'rrn'];
	var REQ_HOOFD = ['adres', 'postcode', 'plaats', 'email'];

	/* ---------- hulpfuncties ---------- */

	function el(tag, props) {
		var n = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				var v = props[k];
				if (v === null || v === undefined || v === false) return;
				if (k === 'class') n.className = v;
				else if (k === 'text') n.textContent = v;
				else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v);
				else if (k === 'hidden') n.hidden = !!v;
				else n.setAttribute(k, v === true ? '' : v);
			});
		}
		for (var i = 2; i < arguments.length; i++) {
			var c = arguments[i];
			if (c === null || c === undefined || c === false) continue;
			if (Array.isArray(c)) c.forEach(function (x) { if (x) n.appendChild(typeof x === 'string' ? document.createTextNode(x) : x); });
			else n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		}
		return n;
	}

	function fieldsFor(role) {
		var out = [];
		FIELDS[role === 'hoofd' ? 'hoofd' : 'gezin'].forEach(function (g) { g.fields.forEach(function (f) { out.push(f[0]); }); });
		return out;
	}

	function isValidNiss(raw) {
		var d = String(raw || '').replace(/\D/g, '');
		if (d.length !== 11) return false;
		var base = d.slice(0, 9), chk = Number(d.slice(9));
		return (97 - (Number(base) % 97)) === chk || (97 - (Number('2' + base) % 97)) === chk;
	}

	/** Geboortedatum (dd/mm/jjjj) uit een geldig rrn; null als onbekend (bisnummer zonder datum, ongeldig nummer). */
	function rrnBirth(r) {
		var d = String(r || '').replace(/\D/g, '');
		if (d.length !== 11 || !isValidNiss(d)) return null;
		var yy = Number(d.slice(0, 2)), mm = Number(d.slice(2, 4)), dd = Number(d.slice(4, 6));
		if (mm > 40) mm -= 40; else if (mm > 20) mm -= 20; // bisnummers
		if (!mm || !dd || mm > 12 || dd > 31) return null;
		var before2000 = (97 - (Number(d.slice(0, 9)) % 97)) === Number(d.slice(9));
		return ('0' + dd).slice(-2) + '/' + ('0' + mm).slice(-2) + '/' + ((before2000 ? 1900 : 2000) + yy);
	}

	function fmtRrn(r) {
		var d = String(r || '').replace(/\D/g, '').slice(0, 11), out = d.slice(0, 2);
		if (d.length > 2) out += '.' + d.slice(2, 4);
		if (d.length > 4) out += '.' + d.slice(4, 6);
		if (d.length > 6) out += '-' + d.slice(6, 9);
		if (d.length > 9) out += '.' + d.slice(9, 11);
		return out;
	}

	function normDate(s) {
		var m = String(s || '').trim().match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/);
		if (!m) return String(s || '').trim();
		return ('0' + m[1]).slice(-2) + '/' + ('0' + m[2]).slice(-2) + '/' + m[3];
	}

	function validDate(s) {
		var m = String(s || '').match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
		if (!m) return false;
		var d = new Date(Number(m[3]), Number(m[2]) - 1, Number(m[1]));
		return d.getFullYear() === Number(m[3]) && d.getMonth() === Number(m[2]) - 1 && d.getDate() === Number(m[1]) && Number(m[3]) >= 1900 && d <= new Date();
	}

	function isMinor(s) {
		var v = normDate(s);
		if (!validDate(v)) return false;
		var p = v.split('/').map(Number), now = new Date();
		var age = now.getFullYear() - p[2];
		var mo = now.getMonth() + 1, da = now.getDate();
		if (mo < p[1] || (mo === p[1] && da < p[0])) age--;
		return age < 18;
	}

	function validEmail(s) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(s || '')); }

	function display(key, v, all) {
		v = v == null ? '' : String(v);
		if (key === 'rrn') return v ? fmtRrn(v) : '(leeg)';
		if (key === 'ploeg' && !v && all && all.rijdend === 'Nee') return 'niet-fietser';
		if (key === 'geslacht') return v === 'M' ? 'Man' : (v === 'V' ? 'Vrouw' : '(leeg)');
		return v || '(leeg)';
	}

	function personName(p) {
		return ((p.val.voornaam || '') + ' ' + (p.val.naam || '')).trim() || (p.role === 'hoofd' ? 'Hoofdlid' : 'Nieuw gezinslid');
	}

	function blank(role, naam) {
		var v = {};
		fieldsFor(role).forEach(function (k) { v[k] = ''; });
		v.rijdend = 'Ja';
		if (naam) v.naam = naam;
		return v;
	}

	/* ---------- regels, validatie, wijzigingen ---------- */

	function applyRules(p) {
		if (p.val.rijdend === 'Nee') p.val.ploeg = '';
		if (p.val.burgstaat !== undefined && isMinor(p.val.gebdatum)) p.val.burgstaat = 'Ongehuwd';
	}

	function fieldError(p, key) {
		if (p.stop) return '';
		var v = p.val[key] == null ? '' : String(p.val[key]);
		var se = p.serverErrors && p.serverErrors[key];
		var req = REQ_ALL.concat(p.role === 'hoofd' ? REQ_HOOFD : []);
		if (req.indexOf(key) >= 0 && !v.trim()) return 'Verplicht';
		if (key === 'rrn') {
			if (v.length < 11) return 'Nog ' + (11 - v.length) + ' cijfer(s) te gaan';
			if (!isValidNiss(v)) return 'Ongeldig rijksregisternummer: controlecijfers kloppen niet';
			var dup = S.persons.some(function (o) { return o !== p && !o.stop && o.val.rrn === v; });
			if (dup) return 'Dit nummer komt meer dan eens voor';
		}
		if (key === 'gebdatum' && !validDate(v)) return 'Ongeldige datum (dd/mm/jjjj)';
		if (key === 'email' && v && !validEmail(v)) return 'Ongeldig e-mailadres';
		if (key === 'gsm' && p.role === 'hoofd' && !v.trim() && !String(p.val.telefoon || '').trim()) return 'GSM of telefoon verplicht';
		if (key === 'ploeg' && p.val.rijdend === 'Ja' && !v) return 'Kies een ploeg';
		return se || '';
	}

	function viewField(p, key) {
		var value = p.val[key] == null ? '' : String(p.val[key]);
		var orig = p.orig ? String(p.orig[key] == null ? '' : p.orig[key]) : '';
		var minor = key === 'burgstaat' && isMinor(p.val.gebdatum);
		var disabled = (key === 'ploeg' && p.val.rijdend === 'Nee') || minor;
		var changed = !!p.orig && !p.stop && value !== orig;
		var error = fieldError(p, key);
		// Altijd een echte boolean: classList.toggle(x, undefined) zou de klasse omwisselen.
		var showErr = !!error && !!(S.showErrors || (p.touched && p.touched[key]));
		var hint = '';
		if (key === 'rrn') hint = error ? '' : (changed ? '✓ Geldig · correctie wordt door het secretariaat nagekeken' : '✓ Geldig rijksregisternummer');
		if (key === 'rijdend' && value === 'Nee') hint = 'Steunend lid, rijdt niet mee';
		if (minor) hint = 'Automatisch voor minderjarigen';
		if (key === 'gebdatum' && !hint) hint = 'dd/mm/jjjj';
		var warn = '';
		if (!p.stop && (key === 'gebdatum' || key === 'rrn')) {
			var rb = rrnBirth(p.val.rrn), gd = normDate(p.val.gebdatum);
			if (rb && validDate(gd) && rb !== gd) {
				warn = key === 'gebdatum'
					? 'Komt niet overeen met het rijksregisternummer (' + rb + ')'
					: 'Dit nummer hoort bij geboortedatum ' + rb + ', niet ' + gd;
				hint = '';
			}
		}
		return { value: value, changed: changed, origText: display(key, orig, p.orig), error: error, showErr: showErr, disabled: disabled, hint: hint, warn: warn };
	}

	function computeChanges() {
		var out = [];
		S.persons.forEach(function (p) {
			var name = personName(p);
			if (!p.orig) {
				out.push({ kind: 'nieuw', who: name, text: p.role === 'hoofd' ? 'Nieuw lid' : 'Nieuw gezinslid toevoegen' });
				return;
			}
			if (p.stop) {
				if (p.lid) out.push({ kind: 'stop', who: name, text: 'Lidmaatschap ' + D.jaar + ' niet hernieuwen' });
				return;
			}
			if (!p.lid) out.push({ kind: 'herinschrijving', who: name, text: 'Opnieuw inschrijven' });
			fieldsFor(p.role).forEach(function (k) {
				var o = String(p.orig[k] == null ? '' : p.orig[k]), n = String(p.val[k] == null ? '' : p.val[k]);
				if (o !== n) out.push({ kind: k === 'rrn' ? 'rrn' : 'wijziging', who: name, text: D.labels[k] + ': ' + display(k, o, p.orig) + ' → ' + display(k, n, p.val) });
			});
		});
		return out;
	}

	function countErrors() {
		var n = 0, first = null;
		S.persons.forEach(function (p) {
			if (p.stop) return;
			fieldsFor(p.role).forEach(function (k) {
				if (fieldError(p, k)) { n++; if (!first) first = { p: p, k: k }; }
			});
		});
		return { n: n, first: first };
	}

	var KIND = {
		nieuw: ['Nieuw', 'lwti-chip--new'],
		stop: ['Stopt', 'lwti-chip--stop'],
		wijziging: ['Gewijzigd', 'lwti-chip--chg'],
		rrn: ['Rijksregisternr.', 'lwti-chip--chg'],
		herinschrijving: ['Terug lid', 'lwti-chip--ok']
	};

	/* ---------- opbouw ---------- */

	function buildField(p, key, span) {
		var id = 'lwti-' + p.key + '-' + key;
		var type = TYPE[key] || 'text';
		var r = { key: key, type: type };
		var input;
		if (type === 'select') {
			var opts = [];
			if (key === 'aanspreek') opts = [['', '–'], ['Dhr.', 'Dhr.'], ['Mevr.', 'Mevr.']];
			if (key === 'burgstaat') opts = [['', 'Kies']].concat(D.burgstaten.map(function (b) { return [b, b.replace('/', ' / ')]; }));
			if (key === 'ploeg') opts = [['', 'Kies een ploeg']].concat(D.ploegen.map(function (o) { return [o.value, o.label]; }));
			input = el('select', { id: id, class: 'lwti-fld', name: key },
				opts.map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
			input.addEventListener('change', function () { setVal(p, key, input.value); });
		} else if (type === 'seg') {
			var opts2 = key === 'geslacht' ? [['M', 'Man'], ['V', 'Vrouw']] : [['Ja', 'Ja'], ['Nee', 'Nee']];
			r.btns = opts2.map(function (o) {
				return el('button', { type: 'button', class: 'lwti-seg', 'data-v': o[0], onclick: function () { setVal(p, key, o[0]); } }, o[1]);
			});
			input = el('div', { role: 'group', class: 'lwti-segs', 'aria-labelledby': id + '-l' }, r.btns);
		} else {
			var t = key === 'email' ? 'email' : (key === 'gsm' || key === 'telefoon' || key === 'ice_tel' ? 'tel' : 'text');
			input = el('input', {
				id: id, class: 'lwti-fld', type: t, name: key,
				inputmode: key === 'rrn' || key === 'postcode' ? 'numeric' : null,
				placeholder: key === 'gebdatum' ? 'dd/mm/jjjj' : (key === 'rrn' ? 'jj.mm.dd-xxx.cc' : null),
				autocomplete: key === 'email' ? 'email' : 'off',
				maxlength: key === 'rrn' ? '15' : '100'
			});
			if (key === 'rrn') {
				input.addEventListener('input', function () {
					var pos = input.selectionStart || 0;
					var digitsBefore = input.value.slice(0, pos).replace(/\D/g, '').length;
					var digits = input.value.replace(/\D/g, '').slice(0, 11);
					var f = fmtRrn(digits);
					input.value = f;
					var np = 0, seen = 0;
					while (np < f.length && seen < digitsBefore) { if (/\d/.test(f[np])) seen++; np++; }
					try { input.setSelectionRange(np, np); } catch (e) { /* type zonder selectie */ }
					setVal(p, key, digits, true);
				});
			} else {
				input.addEventListener('input', function () { setVal(p, key, input.value, true); });
			}
			input.addEventListener('blur', function () {
				touch(p, key);
				if (key === 'gebdatum') { var n = normDate(input.value); if (n !== input.value) input.value = n; setVal(p, key, n); }
				else refreshPerson(p);
			});
		}
		r.input = input;
		// Badge onder het veld (naast "was: …"): in smalle kolommen past hij niet naast het label.
		r.badge = el('span', { class: 'lwti-chip lwti-chip--chg lwti-chip--sm' }, 'gewijzigd');
		r.wasVal = el('s');
		r.was = el('div', { class: 'lwti-was', hidden: true }, r.badge, el('span', null, 'was: ', r.wasVal));
		r.hint = el('div', { class: 'lwti-hint', hidden: true });
		r.warn = el('div', { class: 'lwti-warn', hidden: true, role: 'status' });
		r.err = el('div', { class: 'lwti-err', id: id + '-err', hidden: true });
		r.wrap = el('div', { class: 'lwti-cell lwti-span-' + span },
			el('div', { class: 'lwti-lblrow' },
				el(type === 'seg' ? 'span' : 'label', { id: id + '-l', for: type === 'seg' ? null : id, class: 'lwti-lbl' }, D.labels[key])),
			input, r.was, r.hint, r.warn, r.err);
		return r;
	}

	function buildPerson(p) {
		var groups = FIELDS[p.role === 'hoofd' ? 'hoofd' : 'gezin'];
		p.ui = { fields: {} };
		p.ui.head = el('div', { class: 'lwti-card-head' });
		var body = el('div', { class: 'lwti-card-body' }, groups.map(function (g) {
			return el('fieldset', { class: 'lwti-group' },
				el('legend', null, g.title, g.note ? el('span', { class: 'lwti-muted' }, ' · ' + g.note) : null),
				el('div', { class: 'lwti-grid' }, g.fields.map(function (f) {
					var r = buildField(p, f[0], f[1]);
					p.ui.fields[f[0]] = r;
					return r.wrap;
				})));
		}));
		p.ui.body = body;
		p.ui.stopNote = el('p', { class: 'lwti-stopnote', hidden: true });
		p.ui.card = el('section', { class: 'lwti-card', 'aria-label': personName(p) }, p.ui.head, body, p.ui.stopNote);
		return p.ui.card;
	}

	function renderHead(p) {
		var h = p.ui.head, name = personName(p);
		h.textContent = '';
		var nChanged = p.orig && !p.stop ? fieldsFor(p.role).filter(function (k) { return String(p.val[k] || '') !== String(p.orig[k] || ''); }).length : 0;
		var initials = name.split(' ').filter(Boolean).slice(0, 2).map(function (w) { return w[0].toUpperCase(); }).join('') || '+';
		var avatarCls = 'lwti-avatar' + (!p.orig ? ' lwti-avatar--new' : (p.stop ? ' lwti-avatar--stop' : (p.role === 'hoofd' ? ' lwti-avatar--hoofd' : '')));
		var role = p.role === 'hoofd' ? (p.orig ? 'Hoofdlid' : 'Nieuw lid') : (p.orig ? 'Gezinslid' : 'Nieuw gezinslid');
		var left = el('div', { class: 'lwti-who' },
			el('div', { class: avatarCls, 'aria-hidden': 'true' }, initials),
			el('div', null, el('div', { class: 'lwti-role' }, role), el('h2', { class: 'lwti-name' }, name)),
			nChanged ? el('span', { class: 'lwti-chip lwti-chip--chg' }, nChanged + (nChanged > 1 ? ' wijzigingen' : ' wijziging')) : null,
			!p.orig && p.role !== 'hoofd' ? el('span', { class: 'lwti-chip lwti-chip--new' }, 'Nieuw') : null,
			p.stop ? el('span', { class: 'lwti-chip lwti-chip--stop' }, p.lid ? 'Niet hernieuwd' : 'Geen lid in ' + D.vorigJaar) : null);
		h.appendChild(left);
		if (p.role !== 'hoofd' && p.orig) {
			h.appendChild(el('button', { type: 'button', class: 'lwti-btn', onclick: function () { p.stop = !p.stop; refreshAll(); } },
				p.stop ? (p.lid ? 'Toch hernieuwen' : 'Inschrijven voor ' + D.jaar) : 'Niet hernieuwen'));
		}
		if (p.role !== 'hoofd' && !p.orig) {
			h.appendChild(el('button', { type: 'button', class: 'lwti-btn lwti-btn--danger', onclick: function () {
				S.persons = S.persons.filter(function (x) { return x !== p; });
				renderPersons();
			} }, 'Verwijderen'));
		}
		p.ui.card.classList.toggle('is-new', !p.orig);
		p.ui.card.classList.toggle('is-stopped', !!p.stop);
		p.ui.body.hidden = !!p.stop;
		p.ui.stopNote.hidden = !p.stop;
		p.ui.stopNote.textContent = p.lid
			? name + ' wordt niet ingeschreven voor ' + D.jaar + '. Het secretariaat zet het lidmaatschap stop; de gegevens blijven bewaard.'
			: name + ' was geen lid in ' + D.vorigJaar + '. Klik op "Inschrijven voor ' + D.jaar + '" om toch in te schrijven.';
	}

	function refreshPerson(p) {
		applyRules(p);
		renderHead(p);
		Object.keys(p.ui.fields).forEach(function (key) {
			var r = p.ui.fields[key], v = viewField(p, key);
			if (r.type === 'seg') {
				r.btns.forEach(function (b) {
					var on = b.getAttribute('data-v') === v.value;
					b.setAttribute('aria-pressed', on ? 'true' : 'false');
					b.classList.toggle('is-on', on);
					b.classList.toggle('is-changed', v.changed && !on);
					b.classList.toggle('is-error', v.showErr);
				});
			} else {
				var shown = key === 'rrn' ? fmtRrn(v.value) : v.value;
				if (document.activeElement !== r.input && r.input.value !== shown) r.input.value = shown;
				if (r.type === 'select') { r.input.value = v.value; r.input.disabled = v.disabled; }
				r.input.classList.toggle('is-changed', v.changed && !v.showErr);
				r.input.classList.toggle('is-error', v.showErr);
				if (v.showErr) { r.input.setAttribute('aria-invalid', 'true'); r.input.setAttribute('aria-describedby', r.err.id); }
				else { r.input.removeAttribute('aria-invalid'); r.input.removeAttribute('aria-describedby'); }
			}
			r.badge.hidden = !v.changed;
			r.was.hidden = !v.changed;
			r.wasVal.textContent = v.origText;
			r.err.hidden = !v.showErr;
			r.err.textContent = v.showErr ? v.error : '';
			r.hint.hidden = !v.hint || v.showErr || (key === 'rrn' && !!v.error);
			r.hint.textContent = v.hint;
			r.warn.hidden = !v.warn || v.showErr;
			r.warn.textContent = v.warn ? '⚠ ' + v.warn : '';
		});
	}

	function setVal(p, key, v, typing) {
		p.val[key] = v;
		if (p.serverErrors) delete p.serverErrors[key];
		if (!typing) touch(p, key);
		// Naamwijziging hoofdlid niet doorgeven; gebdatum en rijdend beïnvloeden andere velden.
		refreshPerson(p);
		if (key === 'rrn') S.persons.forEach(function (o) { if (o !== p) refreshPerson(o); });
		renderSide();
	}

	function touch(p, key) {
		p.touched = p.touched || {};
		p.touched[key] = true;
	}

	function refreshAll() {
		S.persons.forEach(refreshPerson);
		renderSide();
	}

	function renderPersons() {
		ui.list.textContent = '';
		S.persons.forEach(function (p) { ui.list.appendChild(buildPerson(p)); });
		refreshAll();
	}

	function renderSide() {
		var active = S.persons.filter(function (p) { return !p.stop; });
		var riders = active.filter(function (p) { return p.val.rijdend === 'Ja'; }).length;
		ui.type.textContent = active.length > 1 ? 'Familie-inschrijving' : 'Individuele inschrijving';
		ui.count.textContent = active.length + (active.length === 1 ? ' persoon' : ' personen') + ' · ' + riders + ' rijdend';

		ui.roster.textContent = '';
		S.persons.forEach(function (p) {
			var chip = !p.orig ? ['Nieuw', 'lwti-chip--new'] : (p.stop ? ['Stopt', 'lwti-chip--stop'] : ['Hernieuwt', 'lwti-chip--ok']);
			if (p.stop && !p.lid) chip = ['Geen lid', 'lwti-chip--stop'];
			ui.roster.appendChild(el('li', null,
				el('div', null, el('strong', null, personName(p)), el('span', { class: 'lwti-muted' },
					p.stop ? '' : (p.val.rijdend === 'Ja' ? 'Rijdend · ' + (p.val.ploeg || 'ploeg?') : 'Steunend lid'))),
				el('span', { class: 'lwti-chip ' + chip[1] }, chip[0])));
		});

		var changes = computeChanges();
		ui.changesCount.textContent = changes.length ? changes.length + ' te verwerken' : 'geen';
		ui.changes.textContent = '';
		if (!changes.length) ui.changes.appendChild(el('li', { class: 'lwti-muted' }, D.mode === 'leden' ? 'Geen wijzigingen: je bevestigt de gekende gegevens.' : 'Vul het formulier in.'));
		changes.forEach(function (c) {
			var k = KIND[c.kind];
			ui.changes.appendChild(el('li', { class: 'lwti-change' },
				el('div', { class: 'lwti-change-top' }, el('strong', null, c.who), el('span', { class: 'lwti-chip ' + k[1] }, k[0])),
				el('span', null, c.text)));
		});

		var errs = countErrors();
		ui.errText.hidden = !(S.showErrors && errs.n);
		ui.errText.textContent = errs.n === 1 ? 'Nog 1 veld na te kijken.' : 'Nog ' + errs.n + ' velden na te kijken.';
		ui.submit.disabled = S.sending;
		ui.submit.textContent = S.sending ? 'Bezig met versturen…' : 'Inschrijving versturen';
		ui.msg.hidden = !S.message;
		ui.msg.textContent = S.message;
	}

	/* ---------- versturen ---------- */

	function submit() {
		S.message = '';
		if (!S.consent) {
			S.message = 'Gelieve akkoord te gaan met het gebruik van de persoonsgegevens.';
			renderSide();
			ui.consent.focus();
			return;
		}
		var errs = countErrors();
		if (errs.n) {
			S.showErrors = true;
			refreshAll();
			var r = errs.first.p.ui.fields[errs.first.k];
			var target = r.type === 'seg' ? r.btns[0] : r.input;
			r.wrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
			setTimeout(function () { target.focus({ preventScroll: true }); }, 300);
			return;
		}
		S.sending = true;
		renderSide();
		var payload = {
			consent: true,
			persons: S.persons.map(function (p) {
				var v = {};
				fieldsFor(p.role).forEach(function (k) { v[k] = p.val[k] == null ? '' : p.val[k]; });
				return { key: p.key, id: p.id || null, stop: !!p.stop, val: v };
			})
		};
		var body = new FormData();
		body.append('action', 'lwti_submit');
		body.append('nonce', cfg.nonce);
		body.append('website', ui.hp.value);
		body.append('data', JSON.stringify(payload));
		fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (r) { return r.json().catch(function () { return { success: false, data: { message: 'Onverwacht antwoord van de server.' } }; }); })
			.then(function (res) {
				S.sending = false;
				if (res && res.success) {
					S.done = res.data;
					renderDone();
					return;
				}
				var d = (res && res.data) || {};
				S.message = d.message || 'Versturen mislukt.';
				if (d.errors) {
					S.showErrors = true;
					S.persons.forEach(function (p) { p.serverErrors = d.errors[p.key] || null; });
					if (d.errors._) S.message = d.errors._;
					refreshAll();
				} else {
					renderSide();
				}
			})
			.catch(function () {
				S.sending = false;
				S.message = 'Geen verbinding met de server. Probeer opnieuw.';
				renderSide();
			});
	}

	function renderDone() {
		var d = S.done;
		var hoofd = S.persons[0];
		app.textContent = '';
		var list = el('ul', { class: 'lwti-list' });
		if (!d.changes.length) list.appendChild(el('li', { class: 'lwti-muted' }, 'Geen wijzigingen doorgegeven.'));
		d.changes.forEach(function (c) {
			var k = KIND[c.kind] || KIND.wijziging;
			list.appendChild(el('li', { class: 'lwti-done-row' }, el('span', { class: 'lwti-chip ' + k[1] }, k[0]), el('strong', null, c.who), el('span', null, c.text)));
		});
		app.appendChild(el('div', { class: 'lwti-done' },
			el('div', { class: 'lwti-check', 'aria-hidden': 'true' }, '✓'),
			el('h2', { class: 'lwti-title', tabindex: '-1' }, 'Bedankt, ' + (hoofd.val.voornaam || '') + '! Je inschrijving is verstuurd.'),
			el('p', null, 'Het secretariaat verwerkt de gegevens hieronder.' + (d.email ? ' Je ontvangt een kopie op ' + d.email + '.' : '')),
			d.volgnummer ? el('p', { class: 'lwti-volgnr' }, 'Je inschrijvingsnummer: ', el('strong', null, d.volgnummer)) : null,
			el('div', { class: 'lwti-box' }, el('h3', null, d.type + ' · ' + d.count), list),
			d.betaalinfo ? el('div', { class: 'lwti-box' }, el('h3', null, 'Betaling'), el('p', null, d.betaalinfo)) : null));
		var t = app.querySelector('.lwti-title');
		app.scrollIntoView({ behavior: 'smooth', block: 'start' });
		if (t) t.focus({ preventScroll: true });
	}

	/* ---------- start ---------- */

	function renderApp() {
		app.textContent = '';
		var intro = D.mode === 'leden'
			? 'We hebben je gegevens en die van je gezinsleden alvast ingevuld met wat de club van jullie kent. Kijk alles na, pas aan wat niet meer klopt, voeg gezinsleden toe of duid aan wie niet meer meedoet. Het secretariaat krijgt enkel de wijzigingen door.'
			: 'Vul je gegevens in. Gezinsleden op hetzelfde adres kan je samen inschrijven.';
		var notice = null;
		if (D.mode === 'nieuw' && !D.ingelogd) {
			notice = el('p', { class: 'lwti-notice' }, 'Al lid? ', el('a', { href: D.loginUrl }, 'Meld je aan'), ' en je gegevens worden automatisch ingevuld.');
		} else if (D.mode === 'nieuw' && D.ingelogd) {
			notice = el('p', { class: 'lwti-notice' }, 'We vonden geen lidgegevens bij je account. Ben je al lid? Neem contact op met het secretariaat, of vul hieronder alles in.');
		}

		ui.list = el('div', { class: 'lwti-persons' });
		ui.type = el('strong');
		ui.count = el('div', { class: 'lwti-muted lwti-right' });
		ui.roster = el('ul', { class: 'lwti-roster' });
		ui.changesCount = el('span', { class: 'lwti-muted' });
		ui.changes = el('ul', { class: 'lwti-list' });
		ui.errText = el('p', { class: 'lwti-errtext', hidden: true, role: 'status' });
		ui.msg = el('p', { class: 'lwti-errtext', hidden: true, role: 'alert' });
		ui.consent = el('input', { type: 'checkbox', id: 'lwti-consent', onchange: function () { S.consent = ui.consent.checked; if (S.consent) S.message = ''; renderSide(); } });
		ui.submit = el('button', { type: 'button', class: 'lwti-submit', onclick: submit }, 'Inschrijving versturen');
		ui.hp = el('input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' });

		var add = el('button', { type: 'button', class: 'lwti-add', onclick: function () {
			var hoofd = S.persons[0];
			var p = { key: 'n' + (S.nextId++), id: null, role: 'gezin', lid: false, stop: false, orig: null, val: blank('gezin', hoofd ? hoofd.val.naam : '') };
			S.persons.push(p);
			ui.list.appendChild(buildPerson(p));
			refreshAll();
			p.ui.fields.voornaam.input.focus();
		} }, '+ Gezinslid toevoegen (zelfde adres)');

		app.appendChild(el('div', { class: 'lwti-intro' },
			el('div', { class: 'lwti-kicker' }, D.mode === 'leden' ? 'Hernieuwing lidmaatschap' : 'Inschrijving'),
			el('h2', { class: 'lwti-title' }, 'Lidmaatschap ' + D.jaar),
			el('p', null, intro), notice));
		app.appendChild(el('div', { class: 'lwti-layout' },
			el('div', { class: 'lwti-main' }, ui.list, add),
			el('aside', { class: 'lwti-side' },
				el('div', { class: 'lwti-box' },
					el('h3', null, 'Jouw inschrijving'),
					el('div', { class: 'lwti-row' }, el('span', { class: 'lwti-muted' }, 'Type'), ui.type),
					ui.count, ui.roster),
				el('div', { class: 'lwti-box' },
					el('div', { class: 'lwti-row' }, el('h3', null, 'Wijzigingen'), ui.changesCount),
					ui.changes,
					el('p', { class: 'lwti-muted lwti-small' }, 'Deze lijst gaat naar het secretariaat.')),
				el('div', { class: 'lwti-box' },
					el('label', { class: 'lwti-consent', for: 'lwti-consent' }, ui.consent,
						el('span', null, 'Ik ga ermee akkoord dat de persoonsgegevens op dit formulier gebruikt worden door het clubbestuur om de inschrijving bij de VWB te vervolledigen en om nieuwsbrieven, e-mails en post te versturen.')),
					el('div', { class: 'lwti-hp', 'aria-hidden': 'true' }, el('label', null, 'Website ', ui.hp)),
					ui.errText, ui.msg, ui.submit,
					D.betaalinfo ? el('p', { class: 'lwti-muted lwti-small' }, D.betaalinfo) : null))));
		renderPersons();
	}

	function init(data) {
		D = data;
		if (D.mode === 'leden') {
			S.persons = D.persons.map(function (x) {
				var p = { key: 'p' + x.id, id: x.id, role: x.role, lid: !!x.lid, stop: x.role !== 'hoofd' && !x.lid, orig: x.orig, val: {} };
				fieldsFor(p.role).forEach(function (k) { p.val[k] = x.orig[k] == null ? '' : x.orig[k]; });
				return p;
			});
		} else {
			S.persons = [{ key: 'n0', id: null, role: 'hoofd', lid: false, stop: false, orig: null, val: blank('hoofd') }];
		}
		renderApp();
	}

	var fd = new FormData();
	fd.append('action', 'lwti_load');
	fd.append('nonce', cfg.nonce);
	fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
		.then(function (r) { return r.json(); })
		.then(function (res) {
			if (!res || !res.success) throw new Error('load');
			init(res.data);
		})
		.catch(function () {
			app.textContent = '';
			app.appendChild(el('p', { class: 'lwti-errtext' }, 'Het formulier kon niet geladen worden. Herlaad de pagina of contacteer het secretariaat.'));
		});
})();
