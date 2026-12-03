<?php
/**
 * Admin: cartelle (annidabili) per ordinare l'elenco delle sessioni. Solo organizzazione:
 * i giochi e il login non le usano.
 */
declare(strict_types=1);

const CARTELLE_PROFONDITA_MAX = 4;

/** Tutte le cartelle: id => [id, nome, padre_id], in ordine alfabetico. */
function elenco_cartelle(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query('SELECT id, nome, padre_id FROM cartelle ORDER BY nome')->fetchAll() as $r) {
        $out[(int) $r['id']] = ['id' => (int) $r['id'], 'nome' => (string) $r['nome'], 'padre_id' => $r['padre_id'] === null ? null : (int) $r['padre_id']];
    }
    return $out;
}

/** Cartelle in ordine ad albero con il livello di rientro: lista di [cartella, livello]. */
function cartelle_ad_albero(array $cartelle, ?int $padre = null, int $livello = 0): array
{
    $out = [];
    foreach ($cartelle as $c) {
        if ($c['padre_id'] === $padre) {
            $out[] = [$c, $livello];
            array_push($out, ...cartelle_ad_albero($cartelle, $c['id'], $livello + 1));
        }
    }
    return $out;
}

/** Percorso di una cartella per esteso, es. ["Open Day 2026", "Prove"]. */
function percorso_cartella(array $cartelle, ?int $id): array
{
    $out = [];
    while ($id !== null && isset($cartelle[$id]) && count($out) < 50) {
        array_unshift($out, $cartelle[$id]['nome']);
        $id = $cartelle[$id]['padre_id'];
    }
    return $out;
}

/**
 * Stato aperto/chiuso delle cartelle ricordato nel cookie cqp_cartelle ("id:1,id:0", scritto da admin/_inc/layout.php).
 * Vale sia per l'elenco della pagina Sessioni sia per il menu a tendina a sinistra. @return array<int, bool>
 */
function stato_cartelle_cookie(): array
{
    $out = [];
    foreach (explode(',', (string) ($_COOKIE['cqp_cartelle'] ?? '')) as $voce) {
        if (preg_match('/^(\d{1,9}):([01])$/', $voce, $m) === 1) {
            $out[(int) $m[1]] = $m[2] === '1';
        }
    }
    return $out;
}

/** A quanti livelli sta una cartella (le cartelle in cima sono a 1). */
function cartella_profondita(array $cartelle, ?int $id): int
{
    $n = 0;
    while ($id !== null && isset($cartelle[$id]) && $n <= 50) {
        $n++;
        $id = $cartelle[$id]['padre_id'];
    }
    return $n;
}

/** Opzioni <option> di un menu di cartelle, con rientro. */
function opzioni_cartelle(array $cartelle, ?int $scelta, string $vuoto): string
{
    $h = '<option value="">' . htmlspecialchars($vuoto, ENT_QUOTES) . '</option>';
    foreach (cartelle_ad_albero($cartelle) as [$c, $liv]) {
        $h .= '<option value="' . $c['id'] . '"' . ($scelta === $c['id'] ? ' selected' : '') . '>'
            . str_repeat('— ', $liv) . htmlspecialchars($c['nome'], ENT_QUOTES) . '</option>';
    }
    return $h;
}

/** Crea una cartella (dentro $padre, o in cima). @return array{0: bool, 1: string} */
function cartella_crea(PDO $pdo, string $nome, ?int $padre): array
{
    $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
    if ($nome === '' || mb_strlen($nome) > 40) {
        return [false, 'Dai un nome alla cartella (max 40 caratteri).'];
    }
    $cartelle = elenco_cartelle($pdo);
    if ($padre !== null && !isset($cartelle[$padre])) {
        return [false, 'Cartella di destinazione non trovata.'];
    }
    if (cartella_profondita($cartelle, $padre) >= CARTELLE_PROFONDITA_MAX) {
        return [false, 'Troppi livelli di cartelle (max ' . CARTELLE_PROFONDITA_MAX . ').'];
    }
    $pdo->prepare('INSERT INTO cartelle (nome, padre_id) VALUES (?, ?)')->execute([$nome, $padre]);
    return [true, "Cartella «{$nome}» creata."];
}

/** Rinomina una cartella. @return array{0: bool, 1: string} */
function cartella_rinomina(PDO $pdo, int $id, string $nome): array
{
    $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
    if ($nome === '' || mb_strlen($nome) > 40) {
        return [false, 'Nome cartella: da 1 a 40 caratteri.'];
    }
    $pdo->prepare('UPDATE cartelle SET nome = ? WHERE id = ?')->execute([$nome, $id]);
    return [true, "Cartella rinominata «{$nome}»."];
}

/** Elimina una cartella: sessioni e sottocartelle salgono di un livello (nessuna sessione viene toccata). */
function cartella_elimina(PDO $pdo, int $id): array
{
    $cartelle = elenco_cartelle($pdo);
    if (!isset($cartelle[$id])) {
        return [false, 'Cartella non trovata.'];
    }
    $padre = $cartelle[$id]['padre_id'];
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE cartelle SET padre_id = ? WHERE padre_id = ?')->execute([$padre, $id]);
    $pdo->prepare('UPDATE sessioni SET cartella_id = ? WHERE cartella_id = ?')->execute([$padre, $id]);
    $pdo->prepare('DELETE FROM cartelle WHERE id = ?')->execute([$id]);
    $pdo->commit();
    return [true, "Cartella «{$cartelle[$id]['nome']}» eliminata: il contenuto è salito di un livello."];
}

/** Id della cartella e di tutte le sue sottocartelle (a qualsiasi livello). */
function cartella_discendenti(array $cartelle, int $id): array
{
    $ids = [$id];
    foreach ($cartelle as $c) {
        if ($c['padre_id'] === $id) {
            array_push($ids, ...cartella_discendenti($cartelle, $c['id']));
        }
    }
    return $ids;
}

/** Quanti livelli occupa una cartella con le sue sottocartelle (da sola = 1). */
function cartella_altezza(array $cartelle, int $id): int
{
    $max = 0;
    foreach ($cartelle as $c) {
        if ($c['padre_id'] === $id) {
            $max = max($max, cartella_altezza($cartelle, $c['id']));
        }
    }
    return $max + 1;
}

/** Sposta una cartella dentro $padre (null = in cima), con il suo contenuto. @return array{0: bool, 1: string} */
function cartella_sposta(PDO $pdo, int $id, ?int $padre): array
{
    $cartelle = elenco_cartelle($pdo);
    if (!isset($cartelle[$id]) || ($padre !== null && !isset($cartelle[$padre]))) {
        return [false, 'Cartella non trovata.'];
    }
    if ($padre !== null && in_array($padre, cartella_discendenti($cartelle, $id), true)) {
        return [false, 'Una cartella non può stare dentro sé stessa o dentro una sua sottocartella.'];
    }
    if (cartella_profondita($cartelle, $padre) + cartella_altezza($cartelle, $id) > CARTELLE_PROFONDITA_MAX) {
        return [false, 'Troppi livelli di cartelle (max ' . CARTELLE_PROFONDITA_MAX . ').'];
    }
    $pdo->prepare('UPDATE cartelle SET padre_id = ? WHERE id = ?')->execute([$padre, $id]);
    return [true, "Cartella «{$cartelle[$id]['nome']}» spostata."];
}
