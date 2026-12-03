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
       . '<link rel="stylesheet" href="' . asset('css/admin.css', '../') . '"></head>';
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
          <span class="nome"><b><?= $e($corrente['nome']) ?></b><small><?= $e(TIPI_GIORNATA[$corrente['tipo']]['etichetta'] ?? $corrente['tipo']) ?> · <?= date('d/m', strtotime($corrente['data'])) ?><?= (int) $corrente['demo'] === 1 ? ' · demo' : '' ?></small></span>
        <?php else: ?>
          <span class="nome"><b>Scegli…</b></span>
        <?php endif; ?>
      </button>
      <div class="pop-s" hidden>
        <?php if (count($tutte) > 7): ?><input type="search" class="cerca-s" placeholder="Cerca sessione…" aria-label="Cerca sessione"><?php endif; ?>
        <div class="elenco-s">
        <?php foreach ($ordine as $cid):
            if (empty($gruppi[$cid])) { continue; } ?>
          <div class="gruppo-s">
            <?php if ($cartelle): ?><p class="tit-s"><?= $cid === 0 ? 'Fuori dalle cartelle' : '📁 ' . $e(implode(' › ', percorso_cartella($cartelle, $cid))) ?></p><?php endif; ?>
            <?php foreach ($gruppi[$cid] as $r): ?>
              <button type="button" class="voce-s<?= (int) $r['id'] === $scelta ? ' qui' : '' ?>" data-id="<?= (int) $r['id'] ?>"
                      data-cerca="<?= $e(mb_strtolower($r['nome'])) ?>">
                <span class="punto <?= $punto($r) ?>"></span>
                <span class="nome"><b><?= $e($r['nome']) ?></b><small><?= $e(TIPI_GIORNATA[$r['tipo']]['etichetta'] ?? $r['tipo']) ?> · <?= date('d/m', strtotime($r['data'])) ?><?= (int) $r['demo'] === 1 ? ' · demo' : '' ?></small></span>
              </button>
            <?php endforeach; ?>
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
           . '<br>fino al ' . date('d/m H:i', strtotime((string) $riga['scade_il']));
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
    const b = ev.target.closest('[data-id]'); if (!b) return;
    if (b.classList.contains('qui')) { chiudi(); return; }
    f.elements.sessione.value = b.dataset.id;
    f.submit();
  });
  cerca?.addEventListener('input', () => {
    const q = cerca.value.trim().toLowerCase();
    f.querySelectorAll('.voce-s').forEach((v) => { v.hidden = q !== '' && !v.dataset.cerca.includes(q); });
    f.querySelectorAll('.gruppo-s').forEach((g) => { g.hidden = g.querySelector('.voce-s:not([hidden])') === null; });
  });
  document.addEventListener('click', (ev) => { if (!f.contains(ev.target)) chiudi(); });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') chiudi(); });
});
document.querySelectorAll('form[data-conferma]').forEach((f) => {
  f.addEventListener('submit', (ev) => {
    if (!confirm(f.dataset.conferma)) ev.preventDefault();
  });
});
</script>
</body></html>
<?php
}
