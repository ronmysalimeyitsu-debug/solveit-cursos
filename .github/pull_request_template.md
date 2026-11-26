## Qué cambia

<!-- En 2 o 3 líneas: qué hace este PR y por qué. -->

## Cómo probarlo en local

<!-- Pasos para que Khris lo reproduzca: qué URL abrir, con qué usuario de prueba, qué comprar en sandbox. -->

## Checklist

- [ ] Funciona en mi entorno local (`docker compose up`) y `/salud.php` responde `"ok": true`
- [ ] No subí `.env`, claves, contraseñas ni datos de clientes reales
- [ ] Todas las consultas SQL usan sentencias preparadas (no concateno variables)
- [ ] Todo lo que se imprime en HTML pasa por `e()`
- [ ] Los formularios que cambian datos llevan token CSRF
- [ ] Las páginas privadas verifican sesión y permiso en el servidor
- [ ] Si toca pagos: el curso se libera solo después de capturar la orden en el servidor y validar estado, monto y moneda
- [ ] Si envía correos: los revisé en Mailpit (http://localhost:8025)
- [ ] Si agrega tablas o columnas: incluí el `.sql` nuevo en `database/init/`
