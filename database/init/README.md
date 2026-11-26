# database/init

Los archivos `.sql` de esta carpeta crean la base de datos.

- **En local** se ejecutan en orden alfabético, y solo cuando la base se crea por primera vez. Para volver a correrlos desde cero (esto borra tu base local):

  ```
  docker compose down -v
  docker compose up -d
  ```

- **En el hosting** Khris los ejecuta a mano desde phpMyAdmin, en el mismo orden.

Reglas:

- Nombra los archivos con un número delante: `001_usuarios.sql`, `002_cursos.sql`, etc. Un cambio posterior a una tabla va en un archivo nuevo (`005_agrega_slug_a_cursos.sql`). No edites uno que ya se ejecutó en el hosting.
- Usa `utf8mb4` y `InnoDB`.
- Los datos de ejemplo deben ser inventados. Nada de clientes reales.
