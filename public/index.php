<?php
session_start();

const DATA_FILE = __DIR__ . '/../data/grades.json';
const MIN_GRADE = 0;
const MAX_GRADE = 20;

function load_data() {
  if (!file_exists(DATA_FILE)) return [];
  $json = file_get_contents(DATA_FILE);
  $arr = json_decode($json, true);
  return is_array($arr) ? $arr : [];
}

function save_data($data) {
  $dir = dirname(DATA_FILE);
  if (!is_dir($dir)) mkdir($dir, 0777, true);
  $fp = fopen(DATA_FILE, 'c+');
  if (!$fp) return false;
  flock($fp, LOCK_EX);
  ftruncate($fp, 0);
  fwrite($fp, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
  fflush($fp);
  flock($fp, LOCK_UN);
  fclose($fp);
  return true;
}

function clean($v) { return htmlspecialchars(trim($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function redirect($qs='') { header("Location: ./?$qs"); exit; }

$data = load_data();
$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id      = clean($_POST['id'] ?? '');
  $name    = clean($_POST['name'] ?? '');
  $course  = clean($_POST['course'] ?? '');
  $grade   = (float)($_POST['grade'] ?? -1);

  $errors = [];
  if ($name === '')   $errors[] = 'El nombre es obligatorio.';
  if ($course === '') $errors[] = 'El curso es obligatorio.';
  if (!is_numeric($grade) || $grade < MIN_GRADE || $grade > MAX_GRADE)
    $errors[] = "La nota debe estar entre ".MIN_GRADE." y ".MAX_GRADE.".";

  if ($errors) {
    $_SESSION['flash'] = ['type'=>'error', 'msg'=>implode('<br>', $errors)];
    if ($id) redirect("action=edit&id=$id");
    redirect();
  }

  if ($id) {
    foreach ($data as &$row) {
      if ($row['id'] === $id) {
        $row['name'] = $name;
        $row['course'] = $course;
        $row['grade'] = $grade;
        $row['updated_at'] = date('c');
        break;
      }
    }
    unset($row);
    save_data($data);
    $_SESSION['flash'] = ['type'=>'ok', 'msg'=>'Registro actualizado.'];
  } else {
    $data[] = [
      'id' => bin2hex(random_bytes(6)),
      'name' => $name,
      'course' => $course,
      'grade' => $grade,
      'created_at' => date('c'),
      'updated_at' => null,
    ];
    save_data($data);
    $_SESSION['flash'] = ['type'=>'ok', 'msg'=>'Nota registrada.'];
  }
  redirect();
}

if ($action === 'delete' && isset($_GET['id'])) {
  $id = clean($_GET['id']);
  $before = count($data);
  $data = array_values(array_filter($data, fn($r) => $r['id'] !== $id));
  if (count($data) !== $before) {
    save_data($data);
    $_SESSION['flash'] = ['type'=>'ok', 'msg'=>'Registro eliminado.'];
  }
  redirect();
}

function average_by_student($rows) {
  $by = [];
  foreach ($rows as $r) {
    $by[$r['name']][] = $r['grade'];
  }
  $avg = [];
  foreach ($by as $name => $grades) {
    $avg[$name] = count($grades) ? array_sum($grades)/count($grades) : 0;
  }
  ksort($avg, SORT_NATURAL|SORT_FLAG_CASE);
  return $avg;
}

$editing = null;
if ($action === 'edit' && isset($_GET['id'])) {
  $id = clean($_GET['id']);
  foreach ($data as $r) if ($r['id'] === $id) { $editing = $r; break; }
}

$averages = average_by_student($data);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Registro de Notas</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <h1>📒 Registro de Notas</h1>

  <?php if (!empty($_SESSION['flash'])): $f=$_SESSION['flash']; unset($_SESSION['flash']); ?>
    <div class="flash <?= $f['type'] ?>"><?= $f['msg'] ?></div>
  <?php endif; ?>

  <section class="card">
    <h2><?= $editing ? 'Editar nota' : 'Agregar nota' ?></h2>
    <form method="post" class="grid">
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= $editing['id'] ?>">
      <?php endif; ?>
      <label>Alumno
        <input name="name" required value="<?= $editing['name'] ?? '' ?>">
      </label>
      <label>Curso
        <input name="course" required value="<?= $editing['course'] ?? '' ?>">
      </label>
      <label>Nota (<?= MIN_GRADE ?>–<?= MAX_GRADE ?>)
        <input name="grade" type="number" step="0.01" min="<?= MIN_GRADE ?>" max="<?= MAX_GRADE ?>" required
               value="<?= isset($editing['grade']) ? $editing['grade'] : '' ?>">
      </label>
      <button type="submit"><?= $editing ? 'Guardar cambios' : 'Registrar' ?></button>
      <?php if ($editing): ?>
        <a class="btn-secondary" href="./">Cancelar</a>
      <?php endif; ?>
    </form>
  </section>

  <section class="card">
    <h2>Listado</h2>
    <?php if (!$data): ?>
      <p>No hay registros aún.</p>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>Alumno</th><th>Curso</th><th>Nota</th><th>Creado</th><th>Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($data as $r): ?>
          <tr>
            <td><?= $r['name'] ?></td>
            <td><?= $r['course'] ?></td>
            <td><strong><?= $r['grade'] ?></strong></td>
            <td><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
            <td class="actions">
              <a href="?action=edit&id=<?= $r['id'] ?>">Editar</a>
              <a class="danger" href="?action=delete&id=<?= $r['id'] ?>" onclick="return confirm('¿Eliminar registro?')">Borrar</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Promedio por alumno</h2>
    <?php if (!$averages): ?>
      <p>Sin datos.</p>
    <?php else: ?>
      <ul class="chips">
        <?php foreach ($averages as $name => $avg): ?>
          <li><span><?= $name ?></span> <b><?= number_format($avg, 2) ?></b></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <footer>
    <small>Proyecto PHP básico • LocalStorage: archivo JSON</small>
  </footer>
</body>
</html>
