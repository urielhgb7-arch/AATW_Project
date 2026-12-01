/* ===================== Présentation ===================== */
function vOverview() {
  const rows = [
    ['US-03 · 08', 'Elziana · Armanda', 'Connexion : erreurs par champ, blocage 1 min après 5 essais, redirection par rôle', 'login', ''],
    ['US-09', 'Fadine', 'Maquettes ; DataTable, champs, badges de statut', 'design-system', ''],
    ['US-13', 'Elziana', 'Élève et parents, un parent payeur, matricule unique', 'eleves', 'Secrétariat'],
    ['US-14 · 16 · 20', 'Amos · Laurel · Armanda', 'Inscription en 3 étapes, frais facultatifs, récapitulatif, lignes de frais générées', 'eleves', 'Secrétariat'],
    ['US-15 · 21', 'Elziana · Fadine', 'FeeStatementTable : dû, payé, reste, statut par ligne, solde total', 'eleves', 'Secrétariat'],
    ['US-19', 'Jean-Eudes', 'Années, classes, frais, barèmes, tranches : listes, formulaires, erreurs', 'parametres', 'Administrateur'],
    ['US-25 · 32', 'Amos · Fadine', 'Encaissement espèces, répartition automatique, reçu numéroté', 'encaissement', 'Secrétariat'],
    ['US-26 · 32', 'Elziana · Fadine', 'Remboursements : demandé → approuvé ou refusé → traité', 'remboursements', 'Comptable'],
    ['US-17 · 30', 'Uriel · Jean-Eudes', 'MomoPaymentDialog : numéro, montant plafonné, attente 2 min, succès ou échec', 'parent', ''],
    ['US-31 · 41', 'Armanda', 'Enfants, relevés, historique, reçus ; 360 px', 'parent', ''],
    ['US-34 · 40', 'Stane · Jean-Eudes', 'Indicateurs et graphiques ; filtres année, classe, période ; export Excel', 'dashboard', 'Administrateur'],
    ['US-35 · 36', 'Amos · Elziana', 'Paiements : filtres, pagination, export Excel', 'transactions', 'Comptable'],
    ['US-24 · 35 · 36', 'Stane · Amos · Elziana', 'Impayés : lignes en retard, filtres, export Excel', 'impayes', 'Comptable'],
    ['US-39', 'Gloria', 'Historique : destinataire, canal, date, résultat', 'notifications', 'Comptable'],
    ['US-42', 'Fadine', 'Cloche : non-lus, liste, marquer comme lu', 'remboursements', 'Administrateur'],
  ];
  return `<div class="doc"><header class="doc-hero"><span class="t-cap">Module de gestion de la scolarité · MVP</span><h1 class="t-display">Maquettes des écrans du backlog</h1><p class="lead">Ces maquettes montrent les écrans et leurs règles. Elles ne remplacent pas le code React : aucune story n’est « Terminée » par ce prototype.</p></header>
    <section><h2>Story par story</h2><div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Story</th><th>Responsable</th><th>Ce que montre la maquette</th><th></th></tr></thead><tbody>${rows.map(([id, who, what, r, role]) => `<tr><td class="mono">${id}</td><td style="white-space:normal">${who}</td><td style="white-space:normal;min-width:220px">${what}</td><td class="r"><a class="btn btn-plain btn-sm" href="#${r}" ${role ? `data-who="${role}"` : ''}>Ouvrir</a></td></tr>`).join('')}</tbody></table></div></div></section>
    <section><h2>Sans écran à maquetter</h2><p>US-01, 02, 04 à 07, 10, 11, 12, 18, 22, 23, 27 à 29, 33, 37, 38, 43 et 44 portent sur le contrat, le backend, les intégrations, les tests, le déploiement ou le socle de code. Les maquettes appliquent leurs règles visibles : rôles (US-04), données de démo (US-11), somme à 100 % (US-12), répartition (US-23), notifications (US-29).</p></section></div>`;
}

/* ===================== Audit ===================== */
function vAudit() {
  const findings = [
    ['Données financières contradictoires', 'Le tableau de bord affiche 66,7 % de recouvrement et « 1 140 000 FCFA encaissés », à côté de « 21 000 000 FCFA ce mois-ci ». Le même élève doit 40 000, 85 000 ou 141 000 FCFA selon l’écran.'],
    ['Trois notions de montant jamais nommées', 'La liste affiche le déjà payé, la fiche le solde, les impayés le retard. Aucun libellé ne permet de les distinguer.'],
    ['Échéancier incohérent', 'Les tranches présentées au parent (75 000 / 85 000 / 75 000) ne correspondent pas au plan 40 / 30 / 30 défini dans les paramètres.'],
    ['Transactions sans détail ni statuts d’échec', 'La liste n’est pas triée, ne montre que des paiements « Confirmé » et ses lignes ne sont pas cliquables. Impossible d’instruire un litige.'],
    ['Contexte perdu', 'Depuis la fiche élève, « Encaisser en espèces » ouvre une page vierge : il faut chercher l’élève à nouveau.'],
    ['Un même lieu, deux noms', '« Remboursements – approuver » et « Remboursements – demander » sur deux lignes. Le rôle affiché sous le logo reste « Administration » pour tout le monde.'],
    ['Décoration sans information', 'Des sur-titres verts en capitales répètent le titre sur chaque écran. La moitié de l’écran de connexion est occupée par un panneau décoratif.'],
    ['Messages et menus redondants', 'Deux erreurs identiques dans le tiroir de remboursement, une entrée « Fermer » dans le menu ⋯, une pagination à 4 lignes pour 6 résultats.'],
    ['Espace Parent pensé pour le bureau', 'Barre d’onglets en haut et tableaux larges, alors que les familles paient sur leur téléphone.'],
  ];
  const keep = ['Les 4 rôles et leurs permissions', 'Inscription, 3 tranches (40/30/30) et frais généraux', 'Double validation des remboursements', 'Paiement MoMo par validation sur téléphone, avec minuteur', 'Inscription en 3 étapes', 'Fiche élève en panneau latéral', 'Reçus téléchargeables'];
  const improve = ['Tableau de bord : indicateurs et graphiques filtrables, export Excel', 'Paiements : statuts réussi, en attente, échoué ; filtres et export Excel', 'Encaissement prérempli depuis la fiche', 'Impayés : filtres et export Excel', 'Remboursements : un seul lieu, actions selon le rôle', 'Espace Parent mobile, onglets en bas', 'Paramètres : années, classes, types de frais, barèmes, tranches'];
  const remove = ['Sur-titres en capitales décoratifs', 'Erreurs dupliquées', 'Entrée « Fermer » dans les menus', 'Pagination artificielle', 'Panneau décoratif de connexion', 'Libellé de rôle erroné', 'Listes déroulantes natives hétérogènes', 'Bascule « Simuler une erreur » (remplacée par de vrais états d’erreur)'];
  const li = (arr, icon, color) => arr.map(x => `<li><span style="color:${color}">${ic(icon, 16, 2)}</span>${x}</li>`).join('');
  return `<div class="doc">
    <header class="doc-hero"><span class="t-cap">Audit · projet Figma Make « Gestion scolaire et paiements MoMo », version 5</span><h1 class="t-display">Une base fonctionnelle solide, desservie par des chiffres qui se contredisent</h1>
      <p class="lead">Les quatre espaces ont été parcourus en mode démo (environ 20 écrans et états). Les règles métier sont justes et ont été conservées. Ce qui fait défaut, c’est la cohérence des montants, l’accès au détail et l’adaptation au mobile.</p></header>
    <section><h2>Périmètre existant</h2><div class="cols">
      <div class="card pcard"><h3 class="t-headline">Administration</h3><p>Tableau de bord, paiements, remboursements à approuver, paramètres (5 onglets).</p></div>
      <div class="card pcard"><h3 class="t-headline">Comptabilité</h3><p>Tableau de bord, paiements, impayés, demandes de remboursement.</p></div>
      <div class="card pcard"><h3 class="t-headline">Secrétariat</h3><p>Liste des élèves, fiche, inscription en 3 étapes, encaissement en espèces.</p></div>
      <div class="card pcard"><h3 class="t-headline">Parent</h3><p>Enfants, paiement MoMo avec attente et confirmation, frais, historique, profil.</p></div></div></section>
    <section><h2>Constats principaux</h2><div class="card">${findings.map(([t, p], i) => `<div class="finding"><span class="n">${String(i + 1).padStart(2, '0')}</span><p><b>${t}</b>${p}</p></div>`).join('')}</div></section>
    <section><h2>Verdict par élément</h2><div class="verdict">
      <div class="card"><span class="badge b-ok">À conserver</span><ul>${li(keep, 'check', 'var(--ok)')}</ul></div>
      <div class="card"><span class="badge b-info">À améliorer</span><ul>${li(improve, 'arrowUR', 'var(--accent)')}</ul></div>
      <div class="card"><span class="badge b-neutral">À supprimer</span><ul>${li(remove, 'x', 'var(--text-2)')}</ul></div></div></section>
    <section><h2>Jeu de données de référence</h2><p>${(() => { const d = stats({ year: '1', cls: '', per: '' }); return `Tous les chiffres sont calculés à partir des lignes de frais et des paiements : ${STUDENTS.length} élèves, ${CLASSES.length} classes, ${YEARS.length} années, ${F(d.due)} dus, ${F(d.paid)} payés, ${F(d.late)} en retard pour ${d.n} élèves.`; })()}</p></section>
  </div>`;
}

/* ===================== Design System ===================== */
function vDS() {
  const colors = [
    ['Canvas', '#F5F5F7', '--canvas', 'Fond d’application'], ['Surface', '#FFFFFF', '--surface', 'Cartes, tableaux'], ['Subtle', '#EFEFF2', '--subtle', 'Segments, pistes'],
    ['Texte', '#1D1D1F', '--text', '16,8:1 sur blanc'], ['Texte secondaire', '#6E6E73', '--text-2', '5,1:1 sur blanc'], ['Bordure', '#E4E4E9', '--line', 'Séparateurs'],
    ['Bleu Lagune', '#1F5BD8', '--accent', '5,9:1 · actions'], ['Bleu survol', '#1849B4', '--accent-hover', 'Survol, info'], ['Bleu doux', '#EEF4FF', '--accent-soft', 'Sélection'],
    ['Succès', '#177245', '--ok', '5,4:1 sur fond succès'], ['Attente', '#9A5200', '--warn', '5,4:1 sur fond attente'], ['Erreur', '#B42318', '--danger', '5,8:1 sur fond erreur'],
    ['MoMo', '#FFCB05', '--mtn', 'Pastille 8 px uniquement'],
  ];
  const type = [['Display', 't-display', '34 / 40 · Semi Bold · −2,4 %', '53,0 %'], ['Title 1', 't-title1', '28 / 34 · Semi Bold · −2 %', 'Transactions'], ['Title 2', 't-title2', '22 / 28 · Semi Bold · −1,6 %', '86 000 FCFA payés'], ['Title 3', 't-title3', '17 / 22 · Semi Bold · −1 %', 'Encaisser des espèces'], ['Headline', 't-headline', '15 / 20 · Semi Bold', 'Recouvrement de l’année'], ['Body', '', '15 / 22 · Regular', 'Le reçu est numéroté automatiquement.'], ['Callout', 't-callout', '14 / 20 · Regular', 'Sènami Houénou · 3ème B'], ['Subhead', 't-sub', '13 / 18 · Regular', 'Reste dû sur cette échéance'], ['Footnote', 't-foot', '12 / 16 · Regular', '64 paiements · 73 % via Mobile Money'], ['Caption', 't-cap', '11 / 14 · Medium · +6 %', 'Section'], ['Mono', 'mono', 'JetBrains Mono 12,5', 'MP-261124-7716']];
  const sp = [4, 8, 12, 16, 20, 24, 32, 40, 48, 64];
  return `<div class="doc">
    <header class="doc-hero"><span class="t-cap">Design System · v1</span><h1 class="t-display">Des fondations communes à tous les écrans</h1><p class="lead">Ces tokens et composants servent à la fois au prototype et à la future bibliothèque Figma. Chaque valeur porte un nom sémantique, jamais une couleur brute.</p></header>
    <section><h2>Couleurs</h2><div class="swatches">${colors.map(([n, h, t, u]) => `<div class="card sw"><div class="chip" style="background:${h}"></div><div class="meta"><b style="font-weight:500">${n}</b><code>${t} · ${h}</code><span class="t-foot muted">${u}</span></div></div>`).join('')}</div></section>
    <section><h2>Typographie</h2><div class="card">${type.map(([n, c, m, s]) => `<div class="typerow"><div><b style="font-weight:500;font-size:14px">${n}</b><br><small>${m}</small></div><div class="${c}" style="min-width:0;overflow-wrap:anywhere">${s}</div></div>`).join('')}</div></section>
    <section><h2>Espacement, rayons, élévations</h2><div class="cols">
      <div class="card pcard"><span class="t-cap">Échelle de 4 px</span>${sp.map(v => `<div class="space-row"><code>space-${v}</code><i style="width:${v * 2}px"></i><span class="muted">${v}</span></div>`).join('')}</div>
      <div class="card pcard"><span class="t-cap">Rayons</span>${[['sm', 6, 'Badges'], ['md', 10, 'Boutons, champs'], ['lg', 14, 'Cartes'], ['xl', 20, 'Modales, sheets']].map(([n, v, u]) => `<div style="display:flex;align-items:center;gap:14px;padding:6px 0"><span style="width:44px;height:44px;border:1.5px solid var(--accent);background:var(--accent-soft);border-radius:${v}px;flex:none"></span><div class="cell-2"><span class="mono">radius-${n} · ${v}</span><small>${u}</small></div></div>`).join('')}</div>
      <div class="card pcard"><span class="t-cap">Élévations</span>${[['1 · Carte', 'var(--e1),0 0 0 1px rgba(0,0,0,.04)'], ['2 · Popover', 'var(--e2)'], ['3 · Modale', 'var(--e3)']].map(([n, s]) => `<div style="padding:10px 0"><div style="height:44px;border-radius:12px;background:var(--surface);box-shadow:${s};display:grid;place-items:center;font-size:13px">${n}</div></div>`).join('')}</div></div></section>
    <section><h2>Boutons</h2><div class="card"><div class="specimen">
      <button class="btn btn-primary">Principal</button><button class="btn btn-primary is-hover">Survol</button><button class="btn btn-primary is-press">Pressé</button><button class="btn btn-primary is-focus">Focus clavier</button><button class="btn btn-primary" disabled>Désactivé</button><span class="spec-label">Principal · une seule action principale par écran</span>
      <button class="btn btn-secondary">${ic('download', 16)}Secondaire</button><button class="btn btn-secondary is-hover">Survol</button><button class="btn btn-plain">Lien d’action</button><button class="btn btn-danger">Refuser</button><button class="btn btn-icon" aria-label="Plus d’actions">${ic('more')}</button><span class="spec-label">Secondaire, texte, destructif, icône · 36 px de haut, 44 px en mobile</span>
      <button class="btn btn-primary btn-sm">Petit</button><button class="btn btn-secondary btn-sm">Petit</button><button class="btn btn-primary btn-lg">Payer 86 000 FCFA</button></div></div></section>
    <section><h2>Champs</h2><div class="card"><div class="specimen" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));align-items:start;gap:20px">
      <div class="field"><label for="ds1">Par défaut</label><input class="input" id="ds1" placeholder="Nom de l’élève"><span class="hint">Texte d’aide</span></div>
      <div class="field"><label for="ds2">Focus</label><input class="input is-focus" id="ds2" value="Lokossou" style="border-color:var(--accent)"></div>
      <div class="field"><label for="ds3">Erreur</label><input class="input is-error" id="ds3" value="01 97 55"><span class="err">${ic('alert', 14)}Le numéro doit compter 10 chiffres.</span></div>
      <div class="field"><label for="ds4">Désactivé</label><input class="input" id="ds4" value="CEG-26-0151" disabled></div>
      <div class="field"><label for="ds5">Montant</label><div class="affix"><input id="ds5" value="86 000"><span>FCFA</span></div></div>
      <div class="field"><label for="ds6">Téléphone</label><div class="affix"><span>+229</span><input id="ds6" value="01 96 10 45 22"></div></div>
      <div class="field"><label for="ds7">Liste</label><select class="select" id="ds7"><option>3ème B — 4 places disponibles</option></select></div>
      <div class="field"><span class="label">Recherche</span><label class="search">${ic('search', 16)}<input class="input" placeholder="Référence ou élève" aria-label="Exemple de recherche"></label></div></div></div></section>
    <section><h2>Statuts et sélection</h2><div class="card"><div class="specimen">
      <span class="badge b-ok">Payé</span><span class="badge b-ok">Confirmé</span><span class="badge b-warn">En attente</span><span class="badge b-warn">Partiel</span><span class="badge b-danger">En retard</span><span class="badge b-danger">Échoué</span><span class="badge b-info">À jour</span><span class="badge b-neutral">À venir</span><span class="spec-label">Badge · 5 tons, toujours un libellé</span>
      ${opChip('momo')}${opChip('cash')}<span class="spec-label">Canal de paiement</span>
      ${seg('dsx', 'b', [['a', 'Toutes'], ['b', 'En attente', 1], ['c', 'Non abouties', 2]])}<button class="chk" role="checkbox" aria-checked="false" aria-label="Exemple non coché"></button><button class="chk" role="checkbox" aria-checked="true" aria-label="Exemple coché">${ic('check', 12, 3)}</button><button class="chk" role="checkbox" aria-checked="mixed" aria-label="Exemple partiel">${ic('minus', 12, 3)}</button><button class="toggle" role="switch" aria-checked="true" aria-label="Exemple activé" data-act="tg"></button><button class="toggle" role="switch" aria-checked="false" aria-label="Exemple désactivé" data-act="tg"></button><span class="spec-label">Contrôle segmenté, cases à cocher, interrupteurs</span></div></div></section>
    <section><h2>Retours et données</h2><div class="cols">
      <div class="card pcard" style="gap:10px"><span class="t-cap">Notices</span><div class="notice n-danger">${ic('alert', 16)}<div><b>86 000 FCFA en retard</b><div>Tranche 1 · 55 jours</div></div></div><div class="notice n-warn">${ic('clock', 16)}<div class="tx">En attente de validation sur le téléphone du payeur.</div></div><div class="notice n-info">${ic('info', 16)}<div class="tx">Les frais d’inscription ne sont pas remboursables.</div></div></div>
      <div class="card kpi"><span class="t-sub muted">Indicateur</span><span class="v">3 220 000<small>FCFA</small></span><span class="t-foot muted">64 paiements · 73 % via MoMo</span><div class="bar" style="margin-top:8px"><i style="width:53%;background:var(--chart-1)"></i></div></div>
      <div class="card pcard" style="gap:10px"><span class="t-cap">Toast</span><div class="toast" style="animation:none;align-self:flex-start">${ic('checkCircle', 16)}3 relances envoyées</div><span class="t-cap" style="margin-top:8px">Aperçu d’e-mail</span><div class="mail"><div class="mail-h"><span><b>Objet</b>Échéance dépassée · Kossi · 86 000 FCFA</span></div><div class="mail-b">Bonjour Mawuli Houénou, la Tranche 1 de Kossi était due le 30/09/2026…</div></div></div></div></section>
    <section><h2>Icônes</h2><p>Lucide, tracé 1,75 px sur une grille de 24 px, affichées en 16, 18 ou 20 px. Pas d’emoji.</p><div class="card" style="padding:12px"><div class="icons">${Object.keys(ICONS).map(k => `<div>${ic(k, 22)}<span>${k}</span></div>`).join('')}</div></div></section>
  </div>`;
}
