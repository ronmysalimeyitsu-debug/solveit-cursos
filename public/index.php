<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Cursos SolveIT</title>
</head>
<body>
  <h1>Cursos SolveIT</h1>
  <p>Módulo en construcción.</p>
<?php if (env('APP_ENV') === 'local'): ?>
  <p>Entorno local: revisa <a href="/salud.php">/salud.php</a>.</p>
<?php endif; ?>
</body>
</html>
