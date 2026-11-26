# Réplica local de solveitvzla.com

Copia de la landing tomada del commit `70d6f86` de SolveitLanding el 2026-11-25.
Se ve en http://localhost:8090 al levantar `docker compose`.

- El chat responde un simulador (`_replica/chat.php`). No llega al bot real ni crea leads en Kommo.
- `analytics.js` no carga Microsoft Clarity.
- Los enlaces a solveitvzla.com apuntan a la réplica.
- Siguen siendo reales los enlaces externos: WhatsApp, Instagram y Calendly. No agendes citas de prueba.

No edites esta carpeta para cambios de fondo: se regenera completa con
`scripts/actualizar-landing.sh`. Si el módulo necesita un cambio en la landing
(por ejemplo, un enlace "Cursos" en el menú), pruébalo aquí y descríbelo en el PR;
Khris lo aplica en el sitio real.
