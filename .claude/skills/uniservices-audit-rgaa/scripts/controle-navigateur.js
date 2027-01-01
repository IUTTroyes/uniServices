// À évaluer dans la page (outil JavaScript du navigateur). Rend des indices, pas un verdict : chacun se confirme à l'écran.
(() => {
  const vis = e => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return r.width > 1 && r.height > 1 && s.visibility !== 'hidden' && !e.closest('[aria-hidden="true"]'); };
  const all = s => [...document.querySelectorAll(s)].filter(vis);
  const txt = e => (e.innerText || '').trim().replace(/\s+/g, ' ');
  const nom = e => (e.getAttribute('aria-label') || (e.getAttribute('aria-labelledby') || '').split(' ').map(i => document.getElementById(i)?.textContent || '').join(' ').trim() || txt(e) || e.getAttribute('title') || [...e.querySelectorAll('img[alt]')].map(i => i.alt).join(' ')).trim();
  const desc = e => `${e.tagName.toLowerCase()} ${(e.querySelector('i')?.className || String(e.className?.baseVal ?? e.className)).slice(0, 40)} "${txt(e).slice(0, 25)}"`;
  const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  const rgba = c => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = c; cv.fillRect(0, 0, 1, 1); const d = cv.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
  const lum = c => { const [r, g, b] = c.map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
  const ratio = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
  const fond = e => { const l = []; for (; e; e = e.parentElement) { const s = getComputedStyle(e); if (s.backgroundImage !== 'none') return null; const c = rgba(s.backgroundColor); if (c[3] > 0) l.push(c); if (c[3] >= 1) break; } let b = [255, 255, 255]; for (const c of l.reverse()) b = b.map((v, i) => c[i] * c[3] + v * (1 - c[3])); return b; };
  const sur = (c, b) => b.map((v, i) => c[i] * c[3] + v * (1 - c[3]));
  const faibles = {};
  for (const e of all('body *')) {
    if (![...e.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()) || e.closest('[disabled],.p-disabled')) continue;
    const s = getComputedStyle(e), b = fond(e); if (!b) continue;
    const t = sur(rgba(s.color), b), r = ratio(t, b);
    const grand = parseFloat(s.fontSize) >= 24 || (parseFloat(s.fontSize) >= 18.66 && +s.fontWeight >= 700);
    if (r < (grand ? 3 : 4.5)) (faibles[`${r.toFixed(1)} ${t.map(Math.round)}/${b.map(Math.round)}`] ??= []).push(txt(e).slice(0, 20));
  }
  const bordures = all('input:not([type=hidden]):not([type=checkbox]):not([type=radio]),textarea,.p-select').flatMap(e => { const s = getComputedStyle(e), b = fond(e.parentElement); if (!b || !parseFloat(s.borderTopWidth)) return []; const r = ratio(sur(rgba(s.borderTopColor), b), b); return r < 3 ? [r.toFixed(1)] : []; });
  const champs = all('input:not([type=hidden]),select,textarea,[role=combobox]');
  const ids = [...document.querySelectorAll('[id]')].map(e => e.id);
  const liens = all('a[href]');
  return JSON.stringify({
    url: location.pathname, titre: document.title, lang: document.documentElement.lang, doctype: !!document.doctype,
    titres: all('h1,h2,h3,h4,h5,h6,[role=heading]').map(h => h.tagName[1] || 'r').join(''),
    reperes: { main: all('main,[role=main]').length, nav: all('nav,[role=navigation]').length, header: all('header').length, footer: all('footer').length },
    idsEnDouble: [...new Set(ids.filter((i, n) => i && ids.indexOf(i) !== n))].slice(0, 5),
    imgSansAlt: all('img:not([alt])').length, images: all('img[alt]').map(i => i.alt).slice(0, 8),
    iconesSvgSansRole: all('svg:not([role]):not([aria-label])').length,
    cadresSansTitre: all('iframe:not([title])').length,
    medias: all('video,audio,object,embed,canvas').map(e => e.tagName).slice(0, 5),
    sansNom: all('button,a[href],[role=button]').filter(e => !nom(e)).map(desc).slice(0, 8),
    liensAmbigus: liens.map(nom).filter(n => /^(accéder|voir|voir plus|cliquez ici|ici|détails|en savoir plus)$/i.test(n)).slice(0, 8),
    champsSansEtiquette: champs.filter(e => !(e.getAttribute('aria-label') || e.getAttribute('aria-labelledby') || (e.id && document.querySelector(`label[for="${CSS.escape(e.id)}"]`)) || e.closest('label'))).map(e => `${e.tagName} ${e.placeholder || e.getAttribute('role') || e.name || ''}`).slice(0, 8),
    groupes: { radios: all('input[type=radio]').length, fieldset: all('fieldset').length },
    autocomplete: champs.map(e => e.getAttribute('autocomplete')).filter(Boolean),
    tableaux: all('table').map(t => ({ titre: !!(t.caption || t.getAttribute('aria-label') || t.getAttribute('aria-labelledby')), th: t.querySelectorAll('th').length, scope: t.querySelectorAll('th[scope]').length, role: t.getAttribute('role') })).slice(0, 5),
    listesHorsListe: all('li').filter(e => !e.closest('ul,ol,menu,[role=menu],[role=listbox],[role=list]')).length,
    statuts: document.querySelectorAll('[aria-live],[role=status],[role=alert]').length,
    nouvellesFenetres: all('a[target=_blank]').length, telechargements: liens.filter(a => a.download || /\.(pdf|docx?|xlsx?|odt)($|\?)/i.test(a.href)).length,
    clicSansClavier: all('div,span,li,i,img,tr,td').filter(e => e._vei?.onClick && !e.hasAttribute('tabindex') && !e.querySelector('a,button,input') && !e.closest('a,button,label')).map(desc).slice(0, 8),
    tabindexPositif: all('[tabindex]').filter(e => +e.getAttribute('tabindex') > 0).length,
    accesskey: all('[accesskey]').length,
    debordement: document.documentElement.scrollWidth - innerWidth,
    contraste: Object.entries(faibles).map(([k, v]) => `${k} x${v.length} (${v[0]})`).slice(0, 8),
    bordures: bordures.length ? `${bordures.length} champ(s), minimum ${Math.min(...bordures)}` : '',
  });
})()
