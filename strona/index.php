<?php
require 'db.php';

$page = $_GET['page'] ?? 'home';
if (!in_array($page, ['home', 'players', 'matches', 'table'], true)) $page = 'home';

// ---- Obsługa formularzy (POST, potem przekierowanie) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $back = 'index.php?page=';
    if ($action === 'add_player') {
        $name = trim($_POST['name'] ?? '');
        $pos = $_POST['position'] ?? '';
        $num = (int)($_POST['number'] ?? 0);
        $okPos = in_array($pos, ['Bramkarz', 'Obrońca', 'Pomocnik', 'Napastnik'], true);
        if ($name === '' || !$okPos || $num < 1 || $num > 99) {
            header('Location: ' . $back . 'players&err=invalid'); exit;
        }
        try {
            $pdo->prepare('INSERT INTO players (name, position, number) VALUES (?,?,?)')->execute([$name, $pos, $num]);
        } catch (PDOException $ex) {
            header('Location: ' . $back . 'players&err=number&n=' . $num); exit;
        }
        header('Location: ' . $back . 'players'); exit;
    }
    if ($action === 'delete_player') {
        $pdo->prepare('DELETE FROM players WHERE id=?')->execute([(int)$_POST['id']]);
        header('Location: ' . $back . 'players'); exit;
    }
    if ($action === 'add_match') {
        $opp = trim($_POST['opponent'] ?? '');
        $date = $_POST['match_date'] ?? '';
        $gf = (int)($_POST['goals_for'] ?? -1);
        $ga = (int)($_POST['goals_against'] ?? -1);
        $validDate = DateTime::createFromFormat('Y-m-d', $date) !== false;
        if ($opp !== '' && $validDate && $gf >= 0 && $ga >= 0) {
            $pdo->prepare('INSERT INTO matches (opponent, match_date, goals_for, goals_against) VALUES (?,?,?,?)')
                ->execute([$opp, $date, $gf, $ga]);
        }
        header('Location: ' . $back . 'matches'); exit;
    }
    if ($action === 'delete_match') {
        $pdo->prepare('DELETE FROM matches WHERE id=?')->execute([(int)$_POST['id']]);
        header('Location: ' . $back . 'matches'); exit;
    }
}

function result_of($m) {
    return $m['goals_for'] > $m['goals_against'] ? 'Wygrana' : ($m['goals_for'] == $m['goals_against'] ? 'Remis' : 'Porażka');
}

$matches = $pdo->query('SELECT * FROM matches ORDER BY match_date DESC, id DESC')->fetchAll();
$tabs = ['home' => 'Strona główna', 'players' => 'Zawodnicy', 'matches' => 'Mecze', 'table' => 'Tabela ligowa'];
?>
<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Football Manager</title>
<link rel="stylesheet" href="style.css">
<style>
  details.league { margin-top: 12px; }
  details.league > summary {
    cursor: pointer;
    list-style: none;
    padding: 12px 16px;
    font-weight: 600;
    font-size: 1.05em;
    border: 1px solid rgba(128,128,128,.35);
    border-radius: 8px;
    background: rgba(128,128,128,.12);
    user-select: none;
  }
  details.league > summary::-webkit-details-marker { display: none; }
  details.league > summary::before {
    content: '▶';
    display: inline-block;
    margin-right: 10px;
    font-size: .8em;
    transition: transform .15s;
  }
  details.league[open] > summary::before { transform: rotate(90deg); }
  details.league > summary:hover { background: rgba(128,128,128,.2); }
  details.league[open] > summary { margin-bottom: 12px; }
</style>
</head>
<body>
<header>
  <h1>Football Manager</h1>
  <nav>
    <?php foreach ($tabs as $key => $label): ?>
      <a class="tab<?= $page === $key ? ' active' : '' ?>" href="index.php?page=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
</header>
<main>

<?php if ($page === 'home'):
    $playersCount = (int)$pdo->query('SELECT COUNT(*) FROM players')->fetchColumn();
    $wins = count(array_filter($matches, fn($m) => result_of($m) === 'Wygrana'));
    $goals = array_sum(array_column($matches, 'goals_for'));
?>
  <h2>Statystyki drużyny</h2>
  <div class="stats">
    <div class="stat"><b><?= $playersCount ?></b><span>Zawodnicy</span></div>
    <div class="stat"><b><?= count($matches) ?></b><span>Rozegrane mecze</span></div>
    <div class="stat"><b><?= $wins ?></b><span>Zwycięstwa</span></div>
    <div class="stat"><b><?= $goals ?></b><span>Strzelone gole</span></div>
  </div>

<?php elseif ($page === 'players'):
    $q = trim($_GET['q'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM players WHERE name LIKE :q OR position LIKE :q OR number LIKE :q ORDER BY number');
    $stmt->execute([':q' => "%$q%"]);
    $players = $stmt->fetchAll();
?>
  <h2>Zawodnicy</h2>
  <form method="post" class="row">
    <input type="hidden" name="action" value="add_player">
    <input name="name" placeholder="Imię i nazwisko" required maxlength="100">
    <select name="position" aria-label="Pozycja">
      <option>Bramkarz</option><option>Obrońca</option><option>Pomocnik</option><option>Napastnik</option>
    </select>
    <input name="number" id="player-number" type="number" min="1" max="99" placeholder="Numer" required>
    <button class="primary">Dodaj zawodnika</button>
  </form>
  <p id="legend" class="legend"></p>
  <script>
    const legends = { 10: 'MESSI', 7: 'Ronaldo' };
    const numInput = document.getElementById('player-number');
    const legend = document.getElementById('legend');
    numInput.addEventListener('input', () => {
      legend.textContent = legends[parseInt(numInput.value, 10)] || '';
    });
  </script>
  <p class="error">
    <?php if (($_GET['err'] ?? '') === 'number'): ?>Numer <?= (int)($_GET['n'] ?? 0) ?> jest już zajęty. Wybierz inny numer.
    <?php elseif (($_GET['err'] ?? '') === 'invalid'): ?>Wypełnij poprawnie wszystkie pola (numer od 1 do 99).<?php endif; ?>
  </p>
  <form method="get" class="row">
    <input type="hidden" name="page" value="players">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Szukaj zawodnika, pozycji lub numeru">
    <button class="primary">Szukaj</button>
  </form>
  <div class="scroll"><table>
    <thead><tr><th>Nr</th><th>Imię i nazwisko</th><th>Pozycja</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): ?>
      <tr><td><?= $p['number'] ?></td><td><?= e($p['name']) ?></td><td><?= e($p['position']) ?></td>
        <td><form method="post" class="inline" onsubmit="return confirm('Usunąć zawodnika?')">
          <input type="hidden" name="action" value="delete_player"><input type="hidden" name="id" value="<?= $p['id'] ?>">
          <button class="del">Usuń</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$players): ?><tr><td colspan="4" class="empty">Brak zawodników.</td></tr><?php endif; ?>
    </tbody>
  </table></div>

<?php elseif ($page === 'matches'): ?>
  <h2>Mecze</h2>
  <form method="post" class="row">
    <input type="hidden" name="action" value="add_match">
    <input name="opponent" placeholder="Przeciwnik" required maxlength="100">
    <input name="match_date" type="date" required>
    <input name="goals_for" type="number" min="0" placeholder="Nasze gole" required>
    <input name="goals_against" type="number" min="0" placeholder="Gole rywala" required>
    <button class="primary">Dodaj mecz</button>
  </form>
  <div class="scroll"><table>
    <thead><tr><th>Data</th><th>Przeciwnik</th><th>Wynik</th><th>Rezultat</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($matches as $m): $r = result_of($m); ?>
      <tr><td><?= e($m['match_date']) ?></td><td><?= e($m['opponent']) ?></td>
        <td><?= $m['goals_for'] ?>:<?= $m['goals_against'] ?></td><td class="res <?= $r ?>"><?= $r ?></td>
        <td><form method="post" class="inline" onsubmit="return confirm('Usunąć mecz?')">
          <input type="hidden" name="action" value="delete_match"><input type="hidden" name="id" value="<?= $m['id'] ?>">
          <button class="del">Usuń</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$matches): ?><tr><td colspan="5" class="empty">Brak meczów.</td></tr><?php endif; ?>
    </tbody>
  </table></div>

<?php else:
    $teams = [TEAM => ['p'=>0,'w'=>0,'d'=>0,'l'=>0,'gf'=>0,'ga'=>0]];
    $add = function (&$t, $gf, $ga) {
        $t['p']++; $t['gf'] += $gf; $t['ga'] += $ga;
        if ($gf > $ga) $t['w']++; elseif ($gf == $ga) $t['d']++; else $t['l']++;
    };
    foreach ($matches as $m) {
        $opp = $m['opponent'];
        $teams[$opp] ??= ['p'=>0,'w'=>0,'d'=>0,'l'=>0,'gf'=>0,'ga'=>0];
        $add($teams[TEAM], $m['goals_for'], $m['goals_against']);
        $add($teams[$opp], $m['goals_against'], $m['goals_for']);
    }
    $rows = [];
    foreach ($teams as $name => $t) { $t['name'] = $name; $t['pts'] = $t['w']*3 + $t['d']; $t['gd'] = $t['gf'] - $t['ga']; $rows[] = $t; }
    usort($rows, fn($a, $b) => [$b['pts'], $b['gd'], $b['gf'], $a['name']] <=> [$a['pts'], $a['gd'], $a['gf'], $b['name']]);
?>
  <h2>Tabela ligowa</h2>
  <div class="scroll"><table>
    <thead><tr><th>#</th><th>Drużyna</th><th>M</th><th>Z</th><th>R</th><th>P</th><th>BZ</th><th>BS</th><th>RB</th><th>Pkt</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $t): ?>
      <tr class="<?= $t['name'] === TEAM ? 'me' : '' ?>">
        <td><?= $i + 1 ?></td><td><?= e($t['name']) ?></td><td><?= $t['p'] ?></td><td><?= $t['w'] ?></td>
        <td><?= $t['d'] ?></td><td><?= $t['l'] ?></td><td><?= $t['gf'] ?></td><td><?= $t['ga'] ?></td>
        <td><?= ($t['gd'] > 0 ? '+' : '') . $t['gd'] ?></td><td><b><?= $t['pts'] ?></b></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="note">Za zwycięstwo 3 pkt, za remis 1 pkt. Wyniki rywali wynikają z meczów Twojej drużyny.</p>

  <?php
    // Top 5 lig świata. Format: [nazwa, wygrane, remisy, porażki, punkty]
    $leagues = [
      'Premier League' => ['date' => '30.11.2026', 'teams' => [
        ['Arsenal', 9, 2, 1, 29],
        ['Manchester City', 7, 2, 3, 23],
        ['Brighton & Hove Albion', 7, 1, 4, 22],
        ['Liverpool', 6, 4, 2, 22],
        ['AFC Bournemouth', 6, 3, 3, 21],
        ['Brentford', 5, 5, 2, 20],
        ['Leeds United', 5, 5, 2, 20],
        ['Tottenham Hotspur', 5, 3, 4, 18],
        ['Hull City', 4, 5, 3, 17],
        ['Everton', 4, 5, 3, 17],
        ['Chelsea', 5, 1, 6, 16],
        ['Newcastle United', 4, 4, 4, 16],
        ['Aston Villa', 3, 6, 3, 15],
        ['Nottingham Forest', 3, 3, 6, 12],
        ['Ipswich Town', 3, 3, 6, 12],
        ['Coventry City', 4, 0, 8, 12],
        ['Fulham', 2, 5, 5, 11],
        ['Sunderland', 2, 3, 7, 9],
        ['Manchester United', 1, 5, 6, 8],
        ['Crystal Palace', 2, 1, 9, 7],
      ]],
      'La Liga' => ['date' => '03.12.2026', 'teams' => [
        ['FC Barcelona', 14, 1, 0, 42],
        ['Real Madrid', 12, 3, 0, 36],
        ['Atlético Madryt', 11, 3, 1, 34],
        ['Real Betis', 8, 3, 3, 27],
        ['Sevilla FC', 6, 4, 4, 22],
        ['Real Sociedad', 7, 1, 7, 22],
        ['Racing Santander', 6, 2, 6, 20],
        ['Athletic Bilbao', 5, 4, 4, 19],
        ['Deportivo Alavés', 5, 4, 5, 19],
        ['Villarreal CF', 5, 3, 6, 18],
        ['Espanyol Barcelona', 4, 4, 6, 16],
        ['CA Osasuna', 4, 4, 6, 16],
        ['Deportivo La Coruña', 3, 6, 5, 15],
        ['Rayo Vallecano', 4, 3, 6, 15],
        ['Celta Vigo', 2, 7, 5, 13],
        ['Valencia CF', 3, 4, 7, 13],
        ['Getafe CF', 3, 4, 7, 13],
        ['Levante UD', 2, 6, 6, 12],
        ['Elche CF', 2, 5, 7, 11],
        ['Málaga CF', 0, 5, 9, 5],
      ]],
      'Serie A' => ['date' => '03.12.2026', 'teams' => [
        ['Lazio', 11, 2, 0, 35],
        ['AS Roma', 10, 3, 0, 33],
        ['Inter Mediolan', 10, 2, 1, 32],
        ['AC Milan', 9, 3, 1, 30],
        ['Como 1907', 9, 2, 2, 29],
        ['Frosinone', 7, 2, 4, 23],
        ['Juventus', 6, 3, 4, 21],
        ['SSC Napoli', 5, 4, 4, 19],
        ['Bologna FC', 5, 4, 4, 19],
        ['Atalanta', 5, 3, 5, 18],
        ['Genoa', 5, 1, 7, 16],
        ['Cagliari', 5, 1, 7, 16],
        ['Torino', 4, 2, 7, 14],
        ['AC Monza', 3, 1, 9, 10],
        ['US Lecce', 3, 1, 9, 10],
        ['Fiorentina', 2, 3, 8, 9],
        ['Udinese', 2, 3, 8, 9],
        ['Sassuolo', 2, 3, 8, 9],
        ['Parma', 2, 2, 9, 8],
        ['Venezia', 2, 1, 10, 7],
      ]],
      'Bundesliga' => ['date' => '03.12.2026', 'teams' => [
        ['Borussia Dortmund', 7, 3, 1, 24],
        ['Bayern Monachium', 6, 5, 0, 23],
        ['SC Freiburg', 7, 2, 2, 23],
        ['RB Lipsk', 7, 1, 3, 22],
        ['Bayer Leverkusen', 7, 1, 3, 22],
        ['Werder Brema', 5, 4, 2, 19],
        ['Eintracht Frankfurt', 4, 4, 3, 16],
        ['FC Augsburg', 4, 3, 4, 15],
        ['VfB Stuttgart', 4, 2, 5, 14],
        ['1. FC Köln', 3, 4, 4, 13],
        ['SC Paderborn 07', 3, 4, 4, 13],
        ['FSV Mainz 05', 4, 1, 6, 13],
        ['SV Elversberg', 4, 1, 6, 13],
        ['Hamburger SV', 4, 1, 6, 13],
        ['TSG Hoffenheim', 4, 0, 7, 12],
        ['Schalke 04', 1, 4, 6, 7],
        ['Union Berlin', 1, 4, 6, 7],
        ['Borussia Mönchengladbach', 1, 2, 8, 5],
      ]],
      'Ligue 1' => ['date' => '03.12.2026', 'teams' => [
        ['Paris Saint-Germain', 9, 2, 1, 29],
        ['Paris FC', 7, 2, 3, 23],
        ['Olympique Marsylia', 7, 0, 5, 21],
        ['Stade Brestois', 6, 3, 3, 21],
        ['Lille OSC', 6, 3, 3, 21],
        ['OGC Nice', 6, 2, 4, 20],
        ['Olympique Lyon', 6, 2, 4, 20],
        ['AS Monaco', 5, 5, 2, 20],
        ['RC Lens', 5, 2, 5, 17],
        ['Toulouse FC', 4, 5, 3, 17],
        ['Stade Rennais', 5, 2, 5, 17],
        ['FC Lorient', 4, 4, 4, 16],
        ['Le Mans FC', 3, 5, 4, 14],
        ['RC Strasbourg', 4, 1, 7, 13],
        ['ESTAC Troyes', 3, 2, 7, 11],
        ['AJ Auxerre', 3, 2, 7, 11],
        ['Angers SCO', 2, 2, 8, 8],
        ['Le Havre AC', 0, 2, 10, 2],
      ]],
    ];
  ?>
  <h2 style="margin-top:32px">Top 5 lig świata</h2>
  <?php foreach ($leagues as $leagueName => $league): ?>
  <details class="league">
    <summary><?= e($leagueName) ?></summary>
    <div class="scroll"><table>
      <thead><tr><th>#</th><th>Drużyna</th><th>M</th><th>Z</th><th>R</th><th>P</th><th>Pkt</th></tr></thead>
      <tbody>
      <?php foreach ($league['teams'] as $i => [$name, $w, $d, $l, $pts]): ?>
        <tr>
          <td><?= $i + 1 ?></td><td><?= e($name) ?></td><td><?= $w + $d + $l ?></td>
          <td><?= $w ?></td><td><?= $d ?></td><td><?= $l ?></td><td><b><?= $pts ?></b></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="note"><?= e($leagueName) ?>: stan na <?= e($league['date']) ?>. Dane wpisane na stałe, więc nie aktualizują się automatycznie.</p>
  </details>
  <?php endforeach; ?>
<?php endif; ?>

</main>
</body>
</html>