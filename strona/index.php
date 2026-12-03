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
function result_class($r) {
    return ['Wygrana' => 'w', 'Remis' => 'd', 'Porażka' => 'l'][$r] ?? 'd';
}
function pl_date($d) {
    $t = strtotime($d);
    return $t ? date('d.m.Y', $t) : $d;
}

$matches = $pdo->query('SELECT * FROM matches ORDER BY match_date DESC, id DESC')->fetchAll();
$tabs = [
    'home'    => ['🏠', 'Strona główna'],
    'players' => ['👥', 'Zawodnicy'],
    'matches' => ['⚽', 'Mecze'],
    'table'   => ['🏆', 'Tabela ligowa'],
];
?>
<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Football Manager</title>
<script>
  // Motyw ustawiany przed wyrenderowaniem strony, żeby nie było mignięcia
  try {
    var t = localStorage.getItem('fm-theme');
    if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    document.documentElement.dataset.theme = t;
  } catch (e) {}
</script>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header>
  <div class="top">
    <h1 title="Kliknij, żeby kopnąć piłkę">Football Manager</h1>
    <button type="button" id="theme" class="theme" aria-label="Przełącz tryb nocny"></button>
  </div>
  <nav>
    <?php foreach ($tabs as $key => [$icon, $label]): ?>
      <a class="tab<?= $page === $key ? ' active' : '' ?>" href="index.php?page=<?= $key ?>"><span aria-hidden="true"><?= $icon ?></span> <?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <span class="ball go" aria-hidden="true">⚽</span>
</header>
<main>

<?php if ($page === 'home'):
    $playersCount = (int)$pdo->query('SELECT COUNT(*) FROM players')->fetchColumn();
    $total = count($matches);
    $wins = count(array_filter($matches, fn($m) => result_of($m) === 'Wygrana'));
    $draws = count(array_filter($matches, fn($m) => result_of($m) === 'Remis'));
    $losses = $total - $wins - $draws;
    $goals = array_sum(array_column($matches, 'goals_for'));
    $winPct = $total ? (int)round($wins / $total * 100) : 0;
    $pct = fn($n) => $total ? round($n / $total * 100, 1) : 0;
    $last = $matches[0] ?? null;
    $form = array_reverse(array_slice($matches, 0, 5)); // od najstarszego do najnowszego
    $formLetter = ['w' => 'Z', 'd' => 'R', 'l' => 'P'];
?>
  <?php if ($last): $lr = result_of($last); ?>
  <section class="board" aria-label="Ostatni mecz">
    <p class="board-label">Ostatni mecz, <?= e(pl_date($last['match_date'])) ?></p>
    <div class="board-row">
      <span class="club home"><?= e(TEAM) ?></span>
      <span class="score" aria-label="Wynik <?= (int)$last['goals_for'] ?> do <?= (int)$last['goals_against'] ?>">
        <span class="digit" style="--d:0"><?= (int)$last['goals_for'] ?></span>
        <span class="sep">:</span>
        <span class="digit" style="--d:1"><?= (int)$last['goals_against'] ?></span>
      </span>
      <span class="club away"><?= e($last['opponent']) ?></span>
    </div>
    <span class="pill pill-<?= result_class($lr) ?>"><?= $lr ?></span>
  </section>
  <?php else: ?>
  <section class="board empty">
    <p>Tablica czeka na pierwszy wynik.</p>
    <a href="index.php?page=matches">Dodaj mecz</a>
  </section>
  <?php endif; ?>

  <h2>Statystyki drużyny</h2>
  <div class="stats">
    <div class="stat"><b data-count="<?= $playersCount ?>"><?= $playersCount ?></b><span>Zawodnicy</span></div>
    <div class="stat"><b data-count="<?= $total ?>"><?= $total ?></b><span>Rozegrane mecze</span></div>
    <div class="stat"><b data-count="<?= $wins ?>"><?= $wins ?></b><span>Zwycięstwa</span></div>
    <div class="stat"><b data-count="<?= $goals ?>"><?= $goals ?></b><span>Strzelone gole</span></div>
  </div>

  <div class="insight">
    <div class="ring" style="--p:<?= $winPct ?>">
      <span><b data-count="<?= $winPct ?>" data-suffix="%"><?= $winPct ?>%</b><small>wygranych</small></span>
    </div>
    <div class="insight-body">
      <h3>Forma, ostatnie 5 meczów</h3>
      <div class="form">
        <?php foreach ($form as $i => $fm): $fc = result_class(result_of($fm)); ?>
          <span class="fb <?= $fc ?>" style="--i:<?= $i ?>" title="<?= e($fm['opponent']) ?> <?= (int)$fm['goals_for'] ?>:<?= (int)$fm['goals_against'] ?>"><?= $formLetter[$fc] ?></span>
        <?php endforeach; ?>
        <?php if (!$form): ?><span class="note">Brak rozegranych meczów.</span><?php endif; ?>
      </div>
      <h3>Bilans</h3>
      <div class="stack" role="img" aria-label="<?= $wins ?> wygranych, <?= $draws ?> remisów, <?= $losses ?> porażek">
        <i class="w" style="--w:<?= $pct($wins) ?>"></i><i class="d" style="--w:<?= $pct($draws) ?>"></i><i class="l" style="--w:<?= $pct($losses) ?>"></i>
      </div>
      <p class="stack-legend">
        <span><i class="dot w"></i><?= $wins ?> zwycięstw</span>
        <span><i class="dot d"></i><?= $draws ?> remisów</span>
        <span><i class="dot l"></i><?= $losses ?> porażek</span>
      </p>
    </div>
  </div>

<?php elseif ($page === 'players'):
    $q = trim($_GET['q'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM players WHERE name LIKE :q OR position LIKE :q OR number LIKE :q ORDER BY number');
    $stmt->execute([':q' => "%$q%"]);
    $players = $stmt->fetchAll();
    $byPos = $pdo->query('SELECT position, COUNT(*) FROM players GROUP BY position')->fetchAll(PDO::FETCH_KEY_PAIR);
    $posClass = ['Bramkarz' => 'gk', 'Obrońca' => 'df', 'Pomocnik' => 'mf', 'Napastnik' => 'fw'];
    $posPlural = ['Bramkarz' => 'Bramkarze', 'Obrońca' => 'Obrońcy', 'Pomocnik' => 'Pomocnicy', 'Napastnik' => 'Napastnicy'];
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
      const text = legends[parseInt(numInput.value, 10)] || '';
      legend.textContent = text;
      legend.classList.remove('pop');
      if (text) { void legend.offsetWidth; legend.classList.add('pop'); }
    });
  </script>
  <p class="error">
    <?php if (($_GET['err'] ?? '') === 'number'): ?>Numer <?= (int)($_GET['n'] ?? 0) ?> jest już zajęty. Wybierz inny numer.
    <?php elseif (($_GET['err'] ?? '') === 'invalid'): ?>Wypełnij poprawnie wszystkie pola (numer od 1 do 99).<?php endif; ?>
  </p>
  <div class="chips">
    <?php foreach ($posPlural as $pos => $plural): $cnt = (int)($byPos[$pos] ?? 0); ?>
      <span class="badge chip pos-<?= $posClass[$pos] ?><?= $cnt ? '' : ' zero' ?>"><?= $plural ?><b><?= $cnt ?></b></span>
    <?php endforeach; ?>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="page" value="players">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Szukaj zawodnika, pozycji lub numeru">
    <button class="primary">Szukaj</button>
  </form>
  <div class="scroll"><table>
    <thead><tr><th>Nr</th><th>Imię i nazwisko</th><th>Pozycja</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): ?>
      <tr><td><span class="num"><?= (int)$p['number'] ?></span></td><td><?= e($p['name']) ?></td>
        <td><span class="badge pos-<?= $posClass[$p['position']] ?? 'mf' ?>"><?= e($p['position']) ?></span></td>
        <td><form method="post" class="inline" data-confirm="Usunąć zawodnika?">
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
    <?php foreach ($matches as $m): $r = result_of($m); $rc = result_class($r); ?>
      <tr class="row-<?= $rc ?>"><td><?= e(pl_date($m['match_date'])) ?></td><td><?= e($m['opponent']) ?></td>
        <td><span class="score-pill"><?= (int)$m['goals_for'] ?>:<?= (int)$m['goals_against'] ?></span></td>
        <td><span class="pill pill-<?= $rc ?>"><?= $r ?></span></td>
        <td><form method="post" class="inline" data-confirm="Usunąć mecz?">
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
    // 'rel' = ile ostatnich miejsc oznaczyć jako strefę spadkową
    $leagues = [
      'Premier League' => ['date' => '30.11.2026', 'rel' => 3, 'teams' => [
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
      'La Liga' => ['date' => '03.12.2026', 'rel' => 3, 'teams' => [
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
      'Serie A' => ['date' => '03.12.2026', 'rel' => 3, 'teams' => [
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
      'Bundesliga' => ['date' => '03.12.2026', 'rel' => 2, 'teams' => [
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
      'Ligue 1' => ['date' => '03.12.2026', 'rel' => 2, 'teams' => [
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
  <?php foreach ($leagues as $leagueName => $league):
      $lt = $league['teams'];
      $n = count($lt);
      $maxPts = max(array_column($lt, 4)) ?: 1;
      $leader = $lt[0];
  ?>
  <details class="league">
    <summary>
      <span class="lname"><?= e($leagueName) ?></span>
      <span class="leader">Lider: <?= e($leader[0]) ?>, <?= (int)$leader[4] ?> pkt</span>
    </summary>
    <div class="scroll"><table>
      <thead><tr><th>#</th><th>Drużyna</th><th>M</th><th>Z</th><th>R</th><th>P</th><th>Pkt</th></tr></thead>
      <tbody>
      <?php foreach ($lt as $i => [$tn, $w, $d, $l, $pts]):
          $zone = $i < 4 ? 'z-top' : ($i >= $n - $league['rel'] ? 'z-rel' : '');
      ?>
        <tr class="<?= $zone ?>" style="--i:<?= $i ?>">
          <td><?= $i + 1 ?></td><td><?= e($tn) ?></td><td><?= $w + $d + $l ?></td>
          <td><?= $w ?></td><td><?= $d ?></td><td><?= $l ?></td>
          <td class="pts"><b><?= $pts ?></b><i class="bar" style="--w:<?= round($pts / $maxPts * 100, 1) ?>"></i></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="zones">
      <span><i class="dot top"></i>Czołowa czwórka</span>
      <span><i class="dot rel"></i>Strefa spadkowa</span>
    </p>
    <p class="note"><?= e($leagueName) ?>: stan na <?= e($league['date']) ?>. Dane wpisane na stałe, więc nie aktualizują się automatycznie.</p>
  </details>
  <?php endforeach; ?>
<?php endif; ?>

</main>
<script>
(() => {
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Przełącznik trybu nocnego
  const root = document.documentElement, themeBtn = document.getElementById('theme');
  const paint = () => themeBtn.textContent = root.dataset.theme === 'dark' ? '☀️' : '🌙';
  paint();
  themeBtn.addEventListener('click', () => {
    root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('fm-theme', root.dataset.theme); } catch (e) {}
    paint();
  });

  // Kliknięcie w tytuł puszcza piłkę jeszcze raz
  const ball = document.querySelector('.ball');
  document.querySelector('header h1').addEventListener('click', () => {
    ball.classList.remove('go'); void ball.offsetWidth; ball.classList.add('go');
  });

  // Liczniki, które narastają od zera
  document.querySelectorAll('[data-count]').forEach(el => {
    const end = +el.dataset.count, suffix = el.dataset.suffix || '';
    if (reduce || !end) { el.textContent = end + suffix; return; }
    const t0 = performance.now(), dur = 1000;
    const tick = now => {
      const k = Math.min((now - t0) / dur, 1);
      el.textContent = Math.round(end * (1 - Math.pow(1 - k, 3))) + suffix;
      if (k < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });

  // Usuwanie: potwierdzenie, animacja wiersza, dopiero potem wysłanie formularza
  document.querySelectorAll('form[data-confirm]').forEach(f => {
    f.addEventListener('submit', ev => {
      if (f.dataset.go) return;
      ev.preventDefault();
      if (!confirm(f.dataset.confirm)) return;
      f.dataset.go = '1';
      const tr = f.closest('tr');
      if (tr) tr.classList.add('removing');
      setTimeout(() => f.submit(), reduce ? 0 : 280);
    });
  });
})();
</script>
</body>
</html>
