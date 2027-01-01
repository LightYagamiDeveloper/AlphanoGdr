<?php
declare(strict_types=1);

require_once __DIR__ . '/../libs/kernel.inc.php';
require_once __DIR__ . '/../libs/libpg.inc.php';
require_once __DIR__ . '/../libs/libgrafica.inc.php';
require_once __DIR__ . '/../libs/libequip.inc.php';


use Alphano\Database\PDOMySQLDriver;

GetIDPG(0);
$pdo = connectDB();

// 1) Carica la mappa dei tipi
$tipi = array_column($pdo->query('SELECT id, nome FROM tipo'), 'nome', 'id');

// 2) Costruisci l'array $oggetto a partire da POST
$oggetto = [];
$oggetto['immagine'] = filter_input(INPUT_POST, 'imgurl', FILTER_SANITIZE_URL) ?? '';
$params = $_POST;
unset($params['azione'], $params['imgurl']);
foreach ($params as $k => $v) {
    $oggetto[$k] = is_string($v) === true ? stripslashes($v) : $v;
}

// 3) Estrarre e sanificare i campi
$shortDesc     = htmlspecialchars($oggetto['shortDesc'] ?? '', ENT_QUOTES, 'UTF-8');
$desc          = nl2br(htmlspecialchars($oggetto['desc'] ?? '', ENT_QUOTES, 'UTF-8'));
$tipoLabel     = (string) ($tipi[(int) ($oggetto['tipo'] ?? 0)] ?? '');
$taglia        = (string) getSize((int) ($oggetto['taglia'] ?? 0));
$peso          = (int) ($oggetto['peso'] ?? 0);
$mani          = (int) ($oggetto['mani'] ?? 0);
$tipoG         = (string) ($oggetto['tipoG'] ?? '');
$sacro         = !empty($oggetto['sacro']);
$restore       = (int) ($oggetto['restore'] ?? 0);
$idCreatore    = (int) ($oggetto['idcreatore'] ?? 0);
$lavorazione   = (string) ($oggetto['lavorazione'] ?? '');
$destinatario  = (string) ($oggetto['destinatario'] ?? '');
$destorg       = (int) ($oggetto['destorg'] ?? 0);
$durata        = (int) ($oggetto['durata'] ?? 0);
$qualityLabel  = (string) getQuality($durata);
$magicimg      = '/imgs/sacro.png';

// 4) Materie prime
$mp      = getMateriePrime($oggetto) ?: [];
$materie = array_keys($mp);
$valori  = array_values($mp);

?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Anteprima Oggetto · <?= htmlspecialchars(TITOLO_SITO, ENT_QUOTES, 'UTF-8') ?></title>


</head>
<body>
  <div class="container-fluid py-4">
    <h1 class="mb-4">Anteprima Oggetto</h1>
    <div class="table-responsive">
      <table class="table table-dark table-bordered">
        <tr class="table-secondary text-center">
          <th colspan="4">Informazioni Oggetto</th>
        </tr>
        <tr>
          <td class="text-center"><?= $shortDesc ?></td>
          <td class="text-center">
            <img
              src="<?= htmlspecialchars((string) ($oggetto['immagine'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
              alt="Immagine Oggetto"
              style="max-width:150px;height:auto">
          </td>
          <td><?= $desc ?></td>
          <td>
            <strong>Tipo:</strong> <?= htmlspecialchars($tipoLabel, ENT_QUOTES, 'UTF-8') ?><br>
            <strong>Taglia:</strong> <?= htmlspecialchars($taglia, ENT_QUOTES, 'UTF-8') ?><br>
            <?php if ($peso > 0): ?><strong>Peso:</strong> <?= (int) $peso ?> Kg<br><?php endif; ?>
            <?php if ($mani > 0 && $tipoG === 'Arma'): ?><strong>Mani:</strong> <?= (int) $mani ?><br><?php endif; ?>
            <?php if ($sacro): ?><img src="<?= htmlspecialchars($magicimg, ENT_QUOTES, 'UTF-8') ?>" alt=""> Oggetto Sacro<br><?php endif; ?>
            <?php if ($restore > 0): ?><strong>Ripristina PF:</strong> <?= (int) $restore ?><br><?php endif; ?>
            <?php if ($idCreatore > 0):
              $nome = (string) GetPGFromID($idCreatore);
            ?>
              <strong>Creatore:</strong>
              <button type="button" onclick="openProfileId('<?= (int) $idCreatore ?>')">
                <?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?>
              </button><br>
            <?php endif; ?>
            <?php if ($lavorazione !== ''): ?><strong>Lavorazione:</strong> <?= htmlspecialchars($lavorazione, ENT_QUOTES, 'UTF-8') ?><br><?php endif; ?>
            <?php if (empty($oggetto['pers']) === false): ?>
              <?php if ($destinatario !== ''): ?><strong>Creato per:</strong> <?= htmlspecialchars($destinatario, ENT_QUOTES, 'UTF-8') ?><br><?php endif; ?>
              <?php if ($destorg > 0): ?><strong>Creato per Org:</strong> <?= htmlspecialchars((string) GetOrg($destorg), ENT_QUOTES, 'UTF-8') ?><br><?php endif; ?>
            <?php endif; ?>
            <strong>Qualità:</strong> <?= htmlspecialchars($qualityLabel, ENT_QUOTES, 'UTF-8') ?><br>
            <strong>Durata:</strong> <?= (int) $durata ?><br>
          </td>
        </tr>
        <tr>
          <td colspan="4">
            <table class="table table-dark">
              <tr>
                <?php foreach ($materie as $m): ?>
                  <th class="text-center"><?= htmlspecialchars((string) $m, ENT_QUOTES, 'UTF-8') ?></th>
                <?php endforeach; ?>
              </tr>
              <tr>
                <?php foreach ($valori as $v): ?>
                  <td class="text-center"><?= htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') ?></td>
                <?php endforeach; ?>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    </div>
  </div>

</body>
</html>
<?php
closePage();