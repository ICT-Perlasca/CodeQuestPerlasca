<?php
/**
 * Admin · Sessioni: elenco, creazione e modifica. Possono essere attive piu' sessioni insieme
 * (ad es. una demo per gli studenti tutor e quelle vere dell'attivita'): ognuna ha la sua password,
 * la sua classifica e i suoi partecipanti. Si entra in quella la cui password si scrive al login.
 */
declare(strict_types=1);

require_once __DIR__ . '/_base.php';

$pdo = db();
$tutte = elenco_sessioni();
$cartelle = elenco_cartelle($pdo);
$conteggi = $pdo->query('SELECT sessione_id, COUNT(*) FROM partecipanti GROUP BY sessione_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$riga = $sidAdmin !== null ? sessione_riga($sidAdmin) : null;
$sessione = sessione_attivita();

/** Selettore di cartella: un campo col percorso e un albero a comparsa (il valore va in <input name="cartella">). */
function selettore_cartella(array $cartelle, ?int $scelta, string $nome = 'cartella', string $vuoto = '(nessuna)'): void
{
    global $e;
    $voce = static fn(string $v, string $icona, string $testo, string $percorso, bool $qui, int $liv): string =>
        '<button type="button" class="riga' . ($qui ? ' qui' : '') . '" data-v="' . $e($v) . '" data-percorso="' . $e($percorso)
        . '" style="padding-left:' . (10 + $liv * 18) . 'px">' . ($liv > 0 ? '<span class="ramo">└</span>' : '') . $icona . ' ' . $e($testo) . '</button>';
    $perc = percorso_cartella($cartelle, $scelta);
    ?>
    <div class="sel-cartella" data-vuoto="<?= $e($vuoto) ?>">
      <input type="hidden" name="<?= $e($nome) ?>" value="<?= $scelta === null ? '' : $scelta ?>">
      <button type="button" class="sel" aria-haspopup="true" aria-expanded="false">
        <span>📁</span><span class="percorso"><?= $perc ? $e(implode(' › ', $perc)) : '<span class="muted">' . $e($vuoto) . '</span>' ?></span>
      </button>
      <div class="pop" hidden>
        <?= $voce('', '🗂️', $vuoto, '', $scelta === null, 0) ?>
        <?php if ($cartelle): ?><div class="sep"></div><?php endif; ?>
        <?php foreach (cartelle_ad_albero($cartelle) as [$c, $liv]):
            echo $voce((string) $c['id'], '📁', $c['nome'], implode(' › ', percorso_cartella($cartelle, $c['id'])), $scelta === $c['id'], $liv);
        endforeach; ?>
      </div>
    </div>
    <?php
}

/** Campi del modulo di una sessione (uguali per creazione e modifica), divisi in sezioni. $v = valori di partenza. */
function campi_sessione(array $v, bool $modifica): void
{
    global $e;
    ?>
    <div class="sez"><h4>1 · Generale</h4><div class="campi">
      <label class="largo">Nome della sessione <span class="muted">per riconoscerla qui, es. "Demo studenti" o "Open Day mattina"</span>
        <input type="text" name="nome" maxlength="60" value="<?= $e($v['nome']) ?>" required>
      </label>
      <div class="cmp">Cartella
        <?php selettore_cartella($GLOBALS['cartelle'], $v['cartella']); ?>
      </div>
      <label>Tipo di giornata
        <select name="tipo" required>
          <?php foreach (TIPI_GIORNATA as $codice => $tg): ?>
            <option value="<?= $e($codice) ?>" <?= $v['tipo'] === $codice ? 'selected' : '' ?>><?= $e($tg['etichetta']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Giorno dell'attività
        <input type="text" name="data" value="<?= $e($v['data'] === '' ? '' : date('d-m-Y', strtotime($v['data']))) ?>" data-maschera="data" inputmode="numeric" maxlength="10" placeholder="gg-mm-aaaa" pattern="\d{2}-\d{2}-\d{4}" title="gg-mm-aaaa" required>
      </label>
      <label>Fine sessione <span class="muted">chiude il login</span>
        <input type="text" name="fine" value="<?= $e($v['fine']) ?>" data-maschera="ora" inputmode="numeric" maxlength="5" placeholder="hh:mm" pattern="([01]\d|2[0-3]):[0-5]\d" title="hh:mm (24 ore)" required>
      </label>
    </div></div>
    <div class="sez"><h4>2 · Accesso ospiti</h4><div class="campi">
      <label>Nome utente <span class="muted">3-30 lettere/numeri</span>
        <input type="text" name="utente" maxlength="30" autocomplete="off" autocapitalize="none" value="<?= $e($v['utente']) ?>" required>
      </label>
      <label class="due">Password <span class="muted">4-30 lettere/numeri</span>
        <span class="riga-form">
          <input type="text" name="ospite_pass" maxlength="30" autocomplete="off" autocapitalize="none" value="<?= $e($v['password']) ?>" required>
          <button type="button" data-genera-pass>🎲 Suggerisci</button>
        </span>
      </label>
    </div></div>
    <div class="sez"><h4>3 · Attestato</h4><div class="campi">
      <label>QR code valido (minuti)
        <input type="number" name="qr_minuti" min="1" max="<?= DIPLOMA_TOKEN_MINUTI_MAX ?>" value="<?= (int) $v['qr_minuti'] ?>" required>
      </label>
      <label class="largo">Download attestati fino al <span class="muted">vuoto = mezzanotte che chiude il giorno dopo</span>
        <input type="text" name="diploma_scadenza" value="<?= $e($v['diploma_scadenza']) ?>" data-maschera="dataora" inputmode="numeric" maxlength="16" placeholder="gg-mm-aaaa hh:mm" pattern="\d{2}-\d{2}-\d{4} ([01]\d|2[0-3]):[0-5]\d" title="gg-mm-aaaa hh:mm (24 ore)">
      </label>
    </div></div>
    <div class="sez"><h4>4 · Opzioni</h4><div class="campi">
      <label class="largo riga-form"><input type="checkbox" name="demo" value="1" <?= $v['demo'] ? 'checked' : '' ?>>
        <span><b>Sessione demo (prova)</b><br><span class="muted">i partecipanti non entrano nel registro permanente e l'attestato non consuma numeri</span></span></label>
      <label class="largo riga-form"><input type="checkbox" name="sblocca_tutto" value="1" <?= $v['sblocca_tutto'] ? 'checked' : '' ?>>
        <span><b>Sblocca tutti i livelli</b><br><span class="muted">si può giocare qualsiasi livello subito, senza risolvere i precedenti (utile per provare i giochi)</span></span></label>
      <?php if ($modifica): ?>
        <label class="largo riga-form"><input type="checkbox" name="attiva" value="1" <?= $v['attiva'] ? 'checked' : '' ?>>
          <span><b>Login aperto</b><br><span class="muted">togli la spunta per chiudere la sessione a mano</span></span></label>
      <?php endif; ?>
    </div></div>
    <?php
}

$aperteOra = 0;
foreach ($tutte as $r) { $aperteOra += stato_sessione($r) === 'attiva' ? 1 : 0; }
$giocatoriTot = array_sum($conteggi);

$oggi = [
    'nome' => '', 'cartella' => null, 'tipo' => 'openday', 'data' => date('Y-m-d'), 'fine' => '', 'utente' => '', 'password' => '',
    'diploma_scadenza' => '', 'qr_minuti' => DIPLOMA_TOKEN_MINUTI, 'demo' => false, 'sblocca_tutto' => false, 'attiva' => true,
];

admin_inizio('sessione.php', 'Sessioni');
?>
<?php if ($tutte): ?>
<div class="testa">
  <p class="muted">Più sessioni possono restare aperte insieme: gli ospiti entrano in quella di cui scrivono utente e password.</p>
  <div class="riga-form">
    <button type="button" data-apri="dlg-cartelle">📁 Gestisci cartelle</button>
    <button type="button" class="primario" data-apri="dlg-nuova">＋ Nuova sessione</button>
  </div>
</div>

<div class="riepilogo">
  <div><strong><?= $aperteOra ?></strong><span class="muted">aperte ora</span></div>
  <div><strong><?= count($tutte) ?></strong><span class="muted">in totale</span></div>
  <div><strong><?= $giocatoriTot ?></strong><span class="muted">giocatori</span></div>
</div>

<div class="strumenti">
  <input type="search" id="cerca" placeholder="Cerca per nome, utente o password…" aria-label="Cerca sessioni">
  <div class="filtri" id="filtri">
    <button type="button" class="on" data-filtro="tutte">Tutte</button>
    <button type="button" data-filtro="aperte">Aperte</button>
    <button type="button" data-filtro="chiuse">Chiuse</button>
    <button type="button" data-filtro="demo">Demo</button>
  </div>
  <?php if ($cartelle): ?>
  <div class="filtri" id="comprimi">
    <button type="button" data-tutte="chiudi" title="Chiudi tutte le cartelle">⊟ Comprimi tutto</button>
    <button type="button" data-tutte="apri" title="Apri tutte le cartelle">⊞ Espandi tutto</button>
  </div>
  <?php endif; ?>
</div>

<section id="elenco">
  <?php
  /** Le card di un gruppo di sessioni. */
  $griglia = function (array $righe) use ($e, $csrf, $sidAdmin, $conteggi): void { ?>
  <div class="sessioni">
    <?php foreach ($righe as $r):
        $st = stato_sessione($r);
        $inCorso = $st === 'attiva';
        $uso = (int) $r['id'] === $sidAdmin;
        $demo = (int) $r['demo'] === 1; ?>
    <article class="sess<?= $uso ? ' uso' : '' ?>" data-aperta="<?= $inCorso ? 1 : 0 ?>" data-demo="<?= $demo ? 1 : 0 ?>"
             data-cerca="<?= $e(mb_strtolower($r['nome'] . ' ' . $r['utente'] . ' ' . $r['password'])) ?>">
      <div class="riga1">
        <div><h3><?= $e($r['nome']) ?><?= $demo ? ' <span class="demo">DEMO</span>' : '' ?></h3>
          <div class="sotto"><?= $e(TIPI_GIORNATA[$r['tipo']]['etichetta'] ?? $r['tipo']) ?> · <?= date('d-m-Y', strtotime($r['data'])) ?></div></div>
        <span class="pill <?= $inCorso ? 'ok' : 'ko' ?>"><?= $inCorso ? 'Aperta' : ($st === 'scaduta' ? 'Scaduta' : 'Chiusa') ?></span>
      </div>
      <div class="cred">
        <div><small>Utente</small><code><?= $e($r['utente']) ?></code></div>
        <div><small>Password</small><code><?= $e($r['password']) ?></code></div>
        <button type="button" data-copia="Utente: <?= $e($r['utente']) ?>&#10;Password: <?= $e($r['password']) ?>">Copia</button>
      </div>
      <div class="piede">
        <div class="giocatori"><?= (int) ($conteggi[$r['id']] ?? 0) ?> <span>giocatori · <?= $inCorso ? 'fino' : 'chiusa' ?> alle <?= date('H:i', strtotime($r['scade_il'])) ?></span></div>
        <?php if ($uso): ?>
          <a class="btn" href="#sessione">In uso · Modifica ↓</a>
        <?php else: ?>
          <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="azione" value="admin_sessione">
            <button type="submit" name="sessione" value="<?= (int) $r['id'] ?>">Gestisci</button></form>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php };

  // sessioni per cartella (una sessione in una cartella cancellata a mano finisce fuori da ogni cartella)
  $perCartella = [];
  foreach ($tutte as $r) {
      $c = $r['cartella_id'] === null ? null : (int) $r['cartella_id'];
      $perCartella[$c !== null && isset($cartelle[$c]) ? $c : 0][] = $r;
  }
  /** Quante sessioni ci sono in una cartella e in tutte le sue sottocartelle. */
  $totale = function (int $id) use (&$totale, $cartelle, $perCartella): int {
      $n = count($perCartella[$id] ?? []);
      foreach ($cartelle as $c) { if ($c['padre_id'] === $id) { $n += $totale($c['id']); } }
      return $n;
  };
  /** Contiene la sessione in uso? Cosi' la sua cartella resta aperta. */
  $contieneUso = function (int $id) use (&$contieneUso, $cartelle, $perCartella, $sidAdmin): bool {
      foreach ($perCartella[$id] ?? [] as $r) { if ((int) $r['id'] === $sidAdmin) { return true; } }
      foreach ($cartelle as $c) { if ($c['padre_id'] === $id && $contieneUso($c['id'])) { return true; } }
      return false;
  };
  $salvato = stato_cartelle_cookie(); // cartelle aperte l'ultima volta (cookie)
  $disegna = function (?int $padre) use (&$disegna, $cartelle, $perCartella, $griglia, $totale, $contieneUso, $salvato, $e): void {
      foreach ($cartelle as $c) {
          if ($c['padre_id'] !== $padre) { continue; } ?>
    <details class="cartella" data-cid="<?= $c['id'] ?>" <?= $contieneUso($c['id']) || ($salvato[$c['id']] ?? false) ? 'open' : '' ?>>
      <summary>📁 <?= $e($c['nome']) ?> <span class="conta">· <?= $totale($c['id']) ?> sessioni</span></summary>
      <div class="linea">
        <?php if (!empty($perCartella[$c['id']])) { $griglia($perCartella[$c['id']]); } ?>
        <?php $disegna($c['id']); ?>
      </div>
    </details>
      <?php }
  };
  $disegna(null);
  if (!empty($perCartella[0])) {
      if ($cartelle) { echo '<p class="lbl">Fuori dalle cartelle</p>'; }
      $griglia($perCartella[0]);
  }
  ?>
  <p class="muted" id="nessuna" hidden>Nessuna sessione corrisponde alla ricerca.</p>
</section>
<p class="muted" style="margin:0">Panoramica, partecipanti e giochi mostrano la sessione scelta con «Gestisci» (o dal menu a sinistra).
  Sulla LIM: <code>classifica.php?s=&lt;numero&gt;</code> mostra la classifica di una sessione precisa (il link «Classifica live» del menu lo fa da solo).</p>

<dialog id="dlg-cartelle">
  <div class="dlg-testa"><h2>📁 Cartelle <span class="muted">· <?= count($cartelle) ?></span></h2><button type="button" data-chiudi>✕</button></div>
  <p class="muted" style="margin:0 0 12px">Servono solo a ordinare l'elenco delle sessioni. Una sessione si mette in una cartella dal suo modulo.</p>

  <form method="post" class="cr-nuova">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="azione" value="cartella_nuova">
    <p class="lbl">Nuova cartella</p>
    <div class="riga-form">
      <input type="text" name="nome" maxlength="40" placeholder="Nome della cartella" required style="flex:2 1 180px">
      <?php selettore_cartella($cartelle, null, 'padre', 'In cima'); ?>
      <button class="primario" type="submit">Crea</button>
    </div>
  </form>

  <p class="lbl" style="margin-top:18px">Le tue cartelle</p>
  <?php if (!$cartelle): ?>
    <p class="muted">Nessuna cartella: creane una qui sopra.</p>
  <?php endif; ?>
  <div class="cr-albero">
  <?php foreach (cartelle_ad_albero($cartelle) as [$c, $liv]):
      $proprie = cartella_discendenti($cartelle, $c['id']);
      $mie = count($perCartella[$c['id']] ?? []); ?>
    <div class="cr" style="margin-left:<?= $liv * 22 ?>px">
      <div class="cr-testa">
        <span class="cr-nome"><?= $liv > 0 ? '<span class="ramo">└</span>' : '' ?>📁 <b><?= $e($c['nome']) ?></b></span>
        <span class="conta"><?= $mie ?> <?= $mie === 1 ? 'sessione' : 'sessioni' ?></span>
        <span class="cr-az">
          <button type="button" data-pannello="rin">✏️ Rinomina</button>
          <button type="button" data-pannello="sp">↪ Sposta</button>
          <form method="post" style="margin:0" data-conferma="Eliminare la cartella «<?= $e($c['nome']) ?>»? Le sessioni al suo interno non vengono cancellate: salgono di un livello.">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $c['id'] ?>">
            <input type="hidden" name="azione" value="cartella_elimina">
            <button class="pericolo" type="submit" aria-label="Elimina la cartella <?= $e($c['nome']) ?>">🗑 Elimina</button>
          </form>
        </span>
      </div>
      <form method="post" class="cr-pannello riga-form" data-p="rin" hidden>
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $c['id'] ?>">
        <input type="hidden" name="azione" value="cartella_rinomina">
        <input type="text" name="nome" maxlength="40" value="<?= $e($c['nome']) ?>" required aria-label="Nuovo nome" style="flex:1 1 200px">
        <button class="primario" type="submit">Salva nome</button>
      </form>
      <form method="post" class="cr-pannello riga-form" data-p="sp" hidden>
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $c['id'] ?>">
        <input type="hidden" name="azione" value="cartella_sposta">
        <span class="muted">Sposta dentro</span>
        <?php selettore_cartella(array_diff_key($cartelle, array_flip($proprie)), $c['padre_id'], 'padre', 'In cima'); ?>
        <button class="primario" type="submit">Sposta</button>
      </form>
    </div>
  <?php endforeach; ?>
  </div>
  <p class="muted" style="margin:14px 0 0;font-size:.85rem">Con «Sposta» una cartella va dentro un'altra insieme al suo contenuto. Eliminare una cartella non cancella le sessioni: salgono di un livello.</p>
</dialog>

<dialog id="dlg-nuova">
  <div class="dlg-testa"><h2>＋ Nuova sessione</h2><button type="button" data-chiudi>✕</button></div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="azione" value="sessione_nuova">
    <?php campi_sessione($oggi, false); ?>
    <div class="riga-form" style="margin-top:16px"><button class="primario" type="submit">Crea la sessione e apri il login</button></div>
  </form>
</dialog>
<?php else: ?>
<section class="card" id="nuova-sessione">
  <h2>Benvenuto: crea la prima sessione</h2>
  <p class="muted">Finché non crei una sessione il login degli ospiti resta chiuso. Per far provare gli studenti tutor crea una sessione <b>demo</b> (con un suo utente e una sua password), poi quelle vere.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="azione" value="sessione_nuova">
    <?php campi_sessione($oggi, false); ?>
    <div class="riga-form" style="margin-top:16px"><button class="primario" type="submit">Crea la sessione e apri il login</button></div>
  </form>
</section>
<?php endif; ?>

<?php if ($riga !== null):
    $tScadenza = strtotime((string) $riga['scade_il']);
    $diplomaManuale = $riga['diploma_scade_il'] !== null;
    $modifica = [
        'nome' => $riga['nome'], 'cartella' => $riga['cartella_id'] === null ? null : (int) $riga['cartella_id'], 'tipo' => $riga['tipo'], 'data' => $riga['data'], 'fine' => date('H:i', $tScadenza),
        'utente' => $riga['utente'], 'password' => $riga['password'],
        'diploma_scadenza' => $diplomaManuale ? date('d-m-Y H:i', strtotime((string) $riga['diploma_scade_il'])) : '',
        'qr_minuti' => diploma_token_minuti(), 'demo' => (int) $riga['demo'] === 1, 'sblocca_tutto' => (int) $riga['sblocca_tutto'] === 1, 'attiva' => (int) $riga['attiva'] === 1,
    ];
    $aperto = evento_aperto();
    $nPart = (int) ($conteggi[$sidAdmin] ?? 0);
?>
<p class="lbl" style="margin:8px 0 -8px">Modifica la sessione in uso</p>
<div class="pannello" id="sessione">
  <section class="card">
    <h2>«<?= $e($riga['nome']) ?>» <span class="pill <?= $aperto ? 'ok' : 'ko' ?>"><?= $aperto ? 'Aperta' : 'Chiusa' ?></span></h2>
    <p class="nota">Le modifiche valgono dal salvataggio.</p>
    <form method="post" id="modulo-sessione">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="azione" value="sessione">
      <?php campi_sessione($modifica, true); ?>
      <details class="durate">
        <summary>Durata dei giochi per tipo di giornata</summary>
        <p class="muted">
        <?php foreach (TIPI_GIORNATA as $codice => $tg): ?>
          <b><?= $e($tg['etichetta']) ?></b> <?= $e($tg['giochi']['durata']) ?> (Duck Coding <?= (int) $tg['giochi']['duck_livelli'] ?> livelli, Binary Lights <?= (int) $tg['giochi']['binary_round'] ?> round, Modifica il gioco <?= (int) $tg['giochi']['palla_missioni'] ?> missioni, Porte logiche <?= count($tg['giochi']['porte_livelli']) ?> livelli, Hack the Web(site) <?= count($tg['giochi']['hack_livelli']) ?> livelli)<?= $codice === array_key_last(TIPI_GIORNATA) ? '.' : ' ·' ?>
        <?php endforeach; ?>
        </p>
      </details>
      <div class="barra-salva">
        <span class="muted" id="modificato" hidden>● Modifiche non salvate</span>
        <span class="azioni" style="margin-left:auto"><button type="reset">Annulla</button><button class="primario" type="submit">Salva sessione</button></span>
      </div>
    </form>
  </section>

  <aside class="laterale">
    <section class="card">
      <h2>Anteprima attestato</h2>
      <div class="anteprima-testo">
        <b><?= $e(mb_strtoupper($sessione['etichetta'] . ' · ' . data_italiana($sessione['data']))) ?></b>
        <p>Si attesta che <i>Nome Cognome</i> <?= $e(testo_partecipazione()) ?></p>
        <p class="muted">PDF scaricato: <code><?= $e(nome_file_diploma(['nickname' => 'Nickname'])) ?></code>
          · download fino al <b><?= date('d-m-Y H:i', diploma_scadenza()) ?></b><?= $diplomaManuale ? '' : ' (automatica)' ?></p>
      </div>
    </section>
    <section class="card pericolo-card zona">
      <h2>Zona pericolosa</h2>
      <form method="post" data-conferma="Chiudere ora il login di questa sessione? Per riaprirla dovrai cambiare l'ora di fine.">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="azione" value="sessione_termina">
        <p class="muted">Chiude subito il login. Anche all'ora di fine si chiude da sola; la classifica resta visibile.</p>
        <button class="pericolo" type="submit" <?= $aperto ? '' : 'disabled' ?>>Termina ora</button>
      </form>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="azione" value="sessione_elimina">
        <p class="muted">Cancella la sessione e i suoi <?= $nPart ?> partecipanti con i punteggi. Il registro permanente resta. Non si può annullare.</p>
        <input type="text" name="conferma" placeholder="Scrivi ELIMINA" autocomplete="off" required>
        <button class="pericolo pieno" type="submit">Elimina la sessione</button>
      </form>
    </section>
  </aside>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('[data-genera-pass]').forEach((b) => b.addEventListener('click', () => {
  const lettere = 'abcdefghjkmnpqrstuvwxyz23456789', r = crypto.getRandomValues(new Uint8Array(8));
  b.closest('label').querySelector('input').value = Array.from(r, (x) => lettere[x % lettere.length]).join('');
}));

// finestre (nuova sessione, cartelle)
document.querySelectorAll('[data-apri]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.apri).showModal()));
document.querySelectorAll('dialog').forEach((d) => {
  d.querySelectorAll('[data-chiudi]').forEach((b) => b.addEventListener('click', () => d.close()));
  d.addEventListener('click', (ev) => { if (ev.target === d) d.close(); }); // clic sullo sfondo
});

// selettore di cartella nei moduli
document.querySelectorAll('.sel-cartella').forEach((w) => {
  const campo = w.querySelector('input[type=hidden]'), sel = w.querySelector('.sel'), pop = w.querySelector('.pop');
  const chiudi = () => { pop.hidden = true; sel.classList.remove('on'); sel.setAttribute('aria-expanded', 'false'); };
  sel.addEventListener('click', (ev) => {
    ev.stopPropagation();
    const apri = pop.hidden;
    document.querySelectorAll('.sel-cartella .pop').forEach((p) => { p.hidden = true; });
    document.querySelectorAll('.sel-cartella .sel').forEach((b) => { b.classList.remove('on'); b.setAttribute('aria-expanded', 'false'); });
    if (apri) { pop.hidden = false; sel.classList.add('on'); sel.setAttribute('aria-expanded', 'true'); }
  });
  pop.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-v]'); if (!b) return;
    campo.value = b.dataset.v;
    sel.querySelector('.percorso').textContent = b.dataset.percorso || w.dataset.vuoto;
    pop.querySelectorAll('.riga').forEach((r) => r.classList.toggle('qui', r === b));
    campo.dispatchEvent(new Event('change', { bubbles: true })); // per "modifiche non salvate"
    chiudi();
  });
  document.addEventListener('click', (ev) => { if (!w.contains(ev.target)) chiudi(); });
  w.closest('form')?.addEventListener('reset', () => setTimeout(() => {
    const iniz = campo.defaultValue; campo.value = iniz;
    const b = [...pop.querySelectorAll('[data-v]')].find((x) => x.dataset.v === iniz);
    sel.querySelector('.percorso').textContent = b?.dataset.percorso || w.dataset.vuoto;
    pop.querySelectorAll('.riga').forEach((r) => r.classList.toggle('qui', r === b));
  }));
});

// pannelli "Rinomina" e "Sposta" di ogni cartella
document.querySelectorAll('.cr').forEach((r) => r.querySelectorAll('[data-pannello]').forEach((b) => b.addEventListener('click', () => {
  const quale = b.dataset.pannello;
  r.querySelectorAll('.cr-pannello').forEach((p) => { p.hidden = p.dataset.p !== quale ? true : !p.hidden; });
  r.querySelectorAll('[data-pannello]').forEach((x) => x.classList.toggle('on', !r.querySelector('.cr-pannello[data-p="' + x.dataset.pannello + '"]').hidden));
  r.querySelector('.cr-pannello:not([hidden]) input[type=text]')?.focus();
})));

// copia utente e password
document.querySelectorAll('[data-copia]').forEach((b) => b.addEventListener('click', async () => {
  const testo = b.dataset.copia, originale = b.textContent;
  try { await navigator.clipboard.writeText(testo); } catch (_) {
    const t = document.createElement('textarea'); t.value = testo; document.body.append(t); t.select();
    try { document.execCommand('copy'); } catch (_) { /* niente */ } t.remove();
  }
  b.textContent = 'Copiato ✓'; setTimeout(() => { b.textContent = originale; }, 1500);
}));

// ricerca e filtri sull'elenco
(() => {
  const cerca = document.getElementById('cerca'), filtri = document.getElementById('filtri');
  if (!cerca || !filtri) return;
  let filtro = 'tutte';
  const applica = () => {
    const q = cerca.value.trim().toLowerCase();
    let visibili = 0;
    document.querySelectorAll('#elenco .sess').forEach((c) => {
      const ok = (!q || c.dataset.cerca.includes(q))
        && (filtro === 'tutte' || (filtro === 'aperte' && c.dataset.aperta === '1') || (filtro === 'chiuse' && c.dataset.aperta === '0') || (filtro === 'demo' && c.dataset.demo === '1'));
      c.hidden = !ok; visibili += ok ? 1 : 0;
    });
    const filtrando = q !== '' || filtro !== 'tutte';
    document.querySelectorAll('#elenco details.cartella').forEach((d) => {
      const dentro = d.querySelector('.sess:not([hidden])') !== null;
      d.hidden = filtrando && !dentro;
      if (filtrando && dentro) d.open = true;
    });
    document.getElementById('nessuna').hidden = visibili > 0;
  };
  cerca.addEventListener('input', applica);
  filtri.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-filtro]'); if (!b) return;
    filtro = b.dataset.filtro;
    filtri.querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b));
    applica();
  });
})();

// cartelle: apri/chiudi tutte; lo stato di ognuna resta nel cookie (lo legge il server, cosi' la pagina nasce gia' cosi')
(() => {
  const cartelle = document.querySelectorAll('#elenco details.cartella');
  if (!cartelle.length) return;
  let filtrando = false;
  cartelle.forEach((d) => d.addEventListener('toggle', () => { if (!filtrando) window.cqpStato.imposta(d.dataset.cid, d.open); }));
  document.getElementById('comprimi')?.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-tutte]'); if (!b) return;
    cartelle.forEach((d) => { d.open = b.dataset.tutte === 'apri'; });
  });
  // mentre si cerca o si filtra le cartelle con risultati si aprono da sole: non e' una scelta da ricordare
  const ricerca = document.getElementById('cerca');
  const segui = () => { filtrando = ricerca.value.trim() !== '' || document.querySelector('#filtri .on')?.dataset.filtro !== 'tutte'; };
  ricerca?.addEventListener('input', segui);
  document.getElementById('filtri')?.addEventListener('click', () => setTimeout(segui));
})();

// avviso "modifiche non salvate" nel modulo di modifica
(() => {
  const m = document.getElementById('modulo-sessione'), av = document.getElementById('modificato');
  if (!m || !av) return;
  m.addEventListener('input', () => { av.hidden = false; });
  m.addEventListener('change', () => { av.hidden = false; });
  m.addEventListener('reset', () => { av.hidden = true; });
})();
</script>
<?php admin_fine(); ?>
