<?php
/**
 * Admin: aspetto delle pagine (testa, menu laterale, chiusura) e messaggi flash.
 * Il CSS e' in assets/css/admin.css.
 */
declare(strict_types=1);

/** Voci del menu: file => [icona, nome]. */
const ADMIN_VOCI = [
    'index.php'        => ['📊', 'Panoramica'],
    'sessione.php'     => ['📅', 'Sessione'],
    'giochi.php'       => ['🎮', 'Giochi'],
    'partecipanti.php' => ['👥', 'Partecipanti'],
    'registro.php'     => ['📒', 'Registro'],
    'sistema.php'      => ['⚙️', 'Sistema'],
];

/**
 * Legge una data scritta dall'admin: gg-mm-aaaa (con " hh:mm" se $conOra), ma accetta anche il formato ISO dei vecchi link.
 * Restituisce null se non e' una data valida (es. 31-02-2026).
 */
function data_da_testo(string $testo, bool $conOra = false): ?DateTime
{
    $testo = trim($testo);
    foreach ($conOra ? ['d-m-Y H:i', 'Y-m-d\TH:i', 'Y-m-d H:i'] : ['d-m-Y', 'Y-m-d'] as $formato) {
        $d = DateTime::createFromFormat('!' . $formato, $testo);
        $err = DateTime::getLastErrors();
        if ($d !== false && ($err === false || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
            return $d;
        }
    }
    return null;
}

function flash(string $messaggio, string $tipo = 'ok'): void
{
    $_SESSION['flash'] = [$tipo, $messaggio];
}

/** Torna alla pagina corrente (mantiene filtri e gioco scelto). */
function torna(): void
{
    $q = array_intersect_key($_GET, ['q' => 1, 'ord' => 1, 'dal' => 1, 'al' => 1, 'g' => 1]);
    header('Location: ' . basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : ''));
    exit;
}

function admin_head(string $titolo): void
{
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex"><title>' . htmlspecialchars($titolo, ENT_QUOTES) . ' · Admin · CodeQuestPerlasca</title>'
       . '<link rel="stylesheet" href="' . asset('css/admin.css', '../') . '">'
       . '<script>window.cqpStato=(function(){var N="cqp_cartelle";function leggi(){var m={},r=document.cookie.match(new RegExp("(?:^|; )"+N+"=([^;]*)"));'
       . 'if(r)decodeURIComponent(r[1]).split(",").forEach(function(v){var p=v.split(":");if(p.length===2)m[p[0]]=p[1];});return m;}'
       . 'return{imposta:function(id,aperto){var m=leggi();m[id]=aperto?"1":"0";var s=Object.keys(m).map(function(k){return k+":"+m[k];}).join(",");'
       . 'document.cookie=N+"="+encodeURIComponent(s)+"; path=/; max-age=31536000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");}};})();</script></head>';
}

/** Menu a comparsa per scegliere la sessione su cui lavora il pannello (raggruppate per cartella). */
function selettore_sessione(array $tutte, ?int $scelta): void
{
    global $e, $csrf;
    try {
        $cartelle = elenco_cartelle(db());
    } catch (PDOException $ex) { // DB vecchio senza la tabella cartelle
        $cartelle = [];
    }
    $gruppi = [];
    foreach ($tutte as $r) {
        $c = $r['cartella_id'] === null ? 0 : (int) $r['cartella_id'];
        $gruppi[isset($cartelle[$c]) ? $c : 0][] = $r;
    }
    $ordine = array_map(static fn(array $x): int => $x[0]['id'], cartelle_ad_albero($cartelle));
    $ordine[] = 0;
    $salvato = stato_cartelle_cookie(); // cartelle aperte/chiuse l'ultima volta (cookie)
    $corrente = null;
    foreach ($tutte as $r) { if ((int) $r['id'] === $scelta) { $corrente = $r; } }
    $punto = static fn(array $r): string => stato_sessione($r) === 'attiva' ? 'ok' : 'ko';
    ?>
    <form method="post" class="scelta-sessione">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="azione" value="admin_sessione">
      <input type="hidden" name="sessione" value="<?= (int) $scelta ?>">
      <p class="etich">Sessione</p>
      <button type="button" class="sel-s" aria-haspopup="true" aria-expanded="false">
        <?php if ($corrente): ?>
          <span class="punto <?= $punto($corrente) ?>"></span>
          <span class="nome"><b><?= $e($corrente['nome']) ?></b><small><?= $e(TIPI_GIORNATA[$corrente['tipo']]['etichetta'] ?? $corrente['tipo']) ?> · <?= date('d-m-Y', strtotime($corrente['data'])) ?><?= (int) $corrente['demo'] === 1 ? ' · demo' : '' ?></small></span>
        <?php else: ?>
          <span class="nome"><b>Scegli…</b></span>
        <?php endif; ?>
      </button>
      <div class="pop-s" hidden>
        <?php if (count($tutte) > 7): ?><input type="search" class="cerca-s" placeholder="Cerca sessione…" aria-label="Cerca sessione"><?php endif; ?>
        <div class="elenco-s">
        <?php foreach ($ordine as $cid):
            if (empty($gruppi[$cid])) { continue; } ?>
          <?php
          // il gruppo della sessione scelta e' sempre aperto; gli altri come li hai lasciati (senza scelte salvate, chiusi se le sessioni sono tante)
          $dentro = false;
          foreach ($gruppi[$cid] as $r) { $dentro = $dentro || (int) $r['id'] === $scelta; }
          $chiuso = $cartelle && !$dentro && (isset($salvato[$cid]) ? !$salvato[$cid] : count($tutte) > 7); ?>
          <div class="gruppo-s<?= $chiuso ? ' chiuso' : '' ?>" data-cid="<?= $cid ?>">
            <?php if ($cartelle): ?>
              <button type="button" class="tit-s" aria-expanded="<?= $chiuso ? 'false' : 'true' ?>">
                <span class="freccia">▾</span><?= $cid === 0 ? 'Fuori dalle cartelle' : '📁 ' . $e(implode(' › ', percorso_cartella($cartelle, $cid))) ?>
                <span class="n"><?= count($gruppi[$cid]) ?></span>
              </button>
            <?php endif; ?>
            <div class="voci-s">
            <?php foreach ($gruppi[$cid] as $r): ?>
              <button type="button" class="voce-s<?= (int) $r['id'] === $scelta ? ' qui' : '' ?>" data-id="<?= (int) $r['id'] ?>"
                      data-cerca="<?= $e(mb_strtolower($r['nome'])) ?>">
                <span class="punto <?= $punto($r) ?>"></span>
                <span class="nome"><b><?= $e($r['nome']) ?></b><small><?= $e(TIPI_GIORNATA[$r['tipo']]['etichetta'] ?? $r['tipo']) ?> · <?= date('d-m-Y', strtotime($r['data'])) ?><?= (int) $r['demo'] === 1 ? ' · demo' : '' ?></small></span>
              </button>
            <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
        </div>
      </div>
      <noscript><select name="sessione">
        <?php foreach ($tutte as $r): ?><option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === $scelta ? ' selected' : '' ?>><?= $e($r['nome']) ?></option><?php endforeach; ?>
      </select><button type="submit">Vai</button></noscript>
    </form>
    <?php
}

/** Apre la pagina: testa, menu laterale, titolo e messaggio flash. */
function admin_inizio(string $file, string $titolo): void
{
    global $e, $csrf;
    global $sidAdmin;
    // senza nessuna sessione il pannello serve a poco: si parte dalla creazione.
    // Restano liberi registro (export dei dati) e sistema (reset).
    if ($sidAdmin === null && !in_array($file, ['sessione.php', 'registro.php', 'sistema.php'], true)) {
        flash('Prima di tutto crea una sessione di gioco.', 'ko');
        header('Location: sessione.php');
        exit;
    }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $riga = $sidAdmin !== null ? sessione_riga($sidAdmin) : null;
    $aperto = evento_aperto();

    admin_head($titolo);
    echo '<body><div class="layout"><nav class="menu"><h1>🛡️ Admin<small>CodeQuestPerlasca</small></h1>';
    $tutte = elenco_sessioni();
    if ($tutte) {
        selettore_sessione($tutte, $sidAdmin);
    }
    foreach (ADMIN_VOCI as $f => [$icona, $nome]) {
        echo '<a href="' . $f . '"' . ($f === $file ? ' class="on"' : '') . '><span>' . $icona . '</span> ' . $nome . '</a>';
    }
    echo '<a href="../classifica.php' . ($sidAdmin !== null ? '?s=' . $sidAdmin : '') . '" target="_blank"><span>🏆</span> Classifica live ↗</a><div class="sp"></div>';
    echo '<div class="live">';
    if ($riga !== null) {
        echo '<span class="stato' . ($aperto ? '' : ' chiuso') . '">' . ($aperto ? 'Sessione aperta' : 'Sessione chiusa') . '</span>'
           . '<br>fino al ' . date('d-m-Y H:i', strtotime((string) $riga['scade_il']));
    } else {
        echo '<span class="stato chiuso">Nessuna sessione</span>';
    }
    echo '</div>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><button type="submit" name="azione" value="logout">🚪 Esci</button></form>';
    echo '</nav><main class="contenuto"><h1>' . $e($titolo) . '</h1>';
    if ($flash) {
        echo '<p class="flash ' . $e($flash[0]) . '" role="status">' . $e($flash[1]) . '</p>';
    }
}

function admin_fine(): void
{
    ?>
</main></div>
<script src="<?= asset('js/comune/avatar.js', '../') ?>"></script>
<script>
'use strict';
document.querySelectorAll('[data-avatar]').forEach((el) => {
  el.textContent = window.AVATAR[el.dataset.avatar] || '🤖';
});
document.querySelectorAll('.scelta-sessione').forEach((f) => {
  const sel = f.querySelector('.sel-s'), pop = f.querySelector('.pop-s'), cerca = f.querySelector('.cerca-s');
  const chiudi = () => { pop.hidden = true; sel.classList.remove('on'); sel.setAttribute('aria-expanded', 'false'); };
  sel.addEventListener('click', (ev) => {
    ev.stopPropagation();
    const apri = pop.hidden;
    if (apri) { pop.hidden = false; sel.classList.add('on'); sel.setAttribute('aria-expanded', 'true'); cerca?.focus(); } else { chiudi(); }
  });
  pop.addEventListener('click', (ev) => {
    const t = ev.target.closest('.tit-s');
    if (t) { // apre/chiude il gruppo di una cartella
      const g = t.closest('.gruppo-s'); g.classList.toggle('chiuso');
      t.setAttribute('aria-expanded', g.classList.contains('chiuso') ? 'false' : 'true');
      window.cqpStato.imposta(g.dataset.cid, !g.classList.contains('chiuso'));
      return;
    }
    const b = ev.target.closest('[data-id]'); if (!b) return;
    if (b.classList.contains('qui')) { chiudi(); return; }
    f.elements.sessione.value = b.dataset.id;
    f.submit();
  });
  cerca?.addEventListener('input', () => {
    const q = cerca.value.trim().toLowerCase();
    pop.classList.toggle('cercando', q !== ''); // cercando si vedono tutti i risultati, anche nei gruppi chiusi
    f.querySelectorAll('.voce-s').forEach((v) => { v.hidden = q !== '' && !v.dataset.cerca.includes(q); });
    f.querySelectorAll('.gruppo-s').forEach((g) => { g.hidden = g.querySelector('.voce-s:not([hidden])') === null; });
  });
  document.addEventListener('click', (ev) => { if (!f.contains(ev.target)) chiudi(); });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') chiudi(); });
});
// campi data/ora scritti a mano: gg-mm-aaaa, hh:mm (24 ore), con i trattini/due punti messi in automatico
document.querySelectorAll('[data-maschera]').forEach((i) => i.addEventListener('input', (ev) => {
  if (ev.inputType && ev.inputType.startsWith('delete')) return;
  const c = i.value.replace(/\D/g, '');
  const dm = (x) => [x.slice(0, 2), x.slice(2, 4), x.slice(4, 8)].filter(Boolean).join('-');
  const hm = (x) => [x.slice(0, 2), x.slice(2, 4)].filter(Boolean).join(':');
  if (i.dataset.maschera === 'data') i.value = dm(c);
  else if (i.dataset.maschera === 'ora') i.value = hm(c.slice(0, 4));
  else i.value = dm(c.slice(0, 8)) + (c.length > 8 ? ' ' + hm(c.slice(8, 12)) : '');
}));
document.querySelectorAll('form[data-conferma]').forEach((f) => {
  f.addEventListener('submit', (ev) => {
    if (!confirm(f.dataset.conferma)) ev.preventDefault();
  });
});
</script>
</body></html>
<?php
}
