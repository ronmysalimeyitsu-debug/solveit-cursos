# Documentación de Desarrollo Web Frontend y Pasarelas de Pago — Cursos SolveIT (`solveit-cursos`)

> **Proyecto:** Módulo de cursos para `solveitvzla.com` (`cursos.solveitvzla.com`)  
> **Stack obligatorio:** PHP 8.3 (SSR nativo) · MariaDB 11.4 · Vanilla JS (ES6) · CSS heredado de `landing/styles.css` · PayPal JS SDK · Stripe Checkout Sessions · Binance Pay API v3  
> **Infraestructura:** Hosting compartido Hostinger (sin Node.js en servidor) · Entorno local Docker  
> **Propósito:** Especificación técnica oficial, registro completo de modificaciones aplicadas, esquema SQL real, orden de Pull Requests y matriz de verificación QA.

---

## 1. Alcance del Proyecto (MVP Actual)

### 1.1 Incluido en esta entrega

1. **Catálogo y ficha de curso:** Portada conservando el título **"Cursos SolveIT"**, listado de cursos activos y vista detallada con temario y resumen de compra multi-pasarela.
2. **Autenticación completa:** Registro (con teléfono opcional), verificación de correo electrónico obligatoria antes de pagar, inicio de sesión, recuperación/restablecimiento de contraseña (`session_version` invalida sesiones previas), límites de intentos (`rate_limits`) y validación estricta de `?next=`.
3. **Pasarelas de pago unificadas:** **PayPal** (Smart Buttons + REST v2), **Stripe** (Checkout Sessions) y **Binance Pay** (API v3 en `USDT` con simulador local), registradas en una sola tabla `ordenes` con 5 estados (`pendiente`, `pagada`, `vencida`, `fallida`, `en_disputa`).
4. **Aula privada y protección de contenido:** Videos MP4/WebM y guías PDF almacenados **fuera de `public/`** (`storage/media/`), servidos únicamente por `/media.php` con validación de sesión, inscripción `ACTIVA`, token HMAC temporal y soporte `HTTP 206 Range`.
5. **Panel de administración (`/admin/`):** Órdenes (filtros por fecha, estado, método y curso + detalle + eventos webhook + exportación CSV protegida), clientes (sin contraseñas ni datos de tarjeta), CRUD completo de cursos/módulos/lecciones/archivos protegidos, y gestión manual de accesos con motivo obligatorio y bitácora de auditoría. Protegido con rol `admin` validado en servidor en cada petición, **2FA de 6 dígitos** y **sesión corta** (15 min inactividad / 2 h absoluto).

### 1.2 Eliminado / Diferido (Fuera de alcance actual)

* Reembolsos automáticos vía webhook (`PAYMENT.CAPTURE.REFUNDED`) y caso **`QA-11`**.
* Certificados de finalización.
* Clase gratis / banner punteado de muestra gratuita / vistas previas.
* Tarjetas premium / paquetes destacados.
* Filtros de catálogo en la vista pública *(los filtros de órdenes en `/admin/ordenes.php` sí están activos)*.

---

## 2. Orden Oficial de los 5 Pull Requests (PR)

Cada bloque se sube en una rama independiente y se prueba desde cero con `docker compose down -v && docker compose up -d --build` antes de abrir PR hacia `main`:

1. **PR 1 — Base de datos y catálogo:**
   * `database/init/001_schema.sql`, `database/init/002_seed_cursos.sql`
   * `storage/.htaccess`, `storage/media/demos/*`, `.gitignore`, `.env.example`, `.github/workflows/ci.yml`, `public/.htaccess`
   * `public/assets/css/tokens.css`, `public/assets/css/styles.css`, `public/assets/js/nav.js`, `public/assets/img/solveit-logo.jpg`, favicons
   * `templates/header.php`, `templates/footer.php`, `templates/support-cards.php`
   * `src/bootstrap.php`, `src/helpers.php`, `src/courses.php`, `src/media.php`
   * `public/index.php`, `public/curso.php`, `public/aula.php`, `public/media.php`, `public/privacidad.php`, `public/garantia.php`, `public/salud.php`
2. **PR 2 — Login y cuentas:**
   * `src/auth.php`, `src/mailer.php`
   * `public/login.php`, `public/registro.php`, `public/verificar-email.php`, `public/recuperar.php`, `public/restablecer.php`, `public/logout.php`, `public/mis-cursos.php`
3. **PR 3 — Panel de administración:**
   * `scripts/crear-admin.php` (primer admin exclusivo por CLI)
   * `src/admin.php`, `templates/admin-nav.php`
   * `public/admin/verificar-2fa.php`, `public/admin/index.php`, `public/admin/ordenes.php`, `public/admin/orden.php`, `public/admin/ordenes-csv.php`, `public/admin/clientes.php`, `public/admin/cliente.php`, `public/admin/cursos.php`, `public/admin/curso-editar.php`
4. **PR 4 — Integración Stripe (+ tabla unificada de órdenes y PayPal):**
   * `src/orders.php`, `src/paypal.php`, `src/stripe.php`
   * `public/api/paypal/create-order.php`, `public/api/paypal/capture-order.php`, `public/api/paypal/webhook.php`
   * `public/api/stripe/create-session.php`, `public/api/stripe/webhook.php`
   * `public/api/orders/status.php`, `public/gracias.php`, `public/assets/js/order-status.js`
5. **PR 5 — Integración Binance Pay (USDT) + Simulador:**
   * `src/binance.php`, `src/binance_simulator.php`
   * `public/api/binance/create-order.php`, `public/api/binance/webhook.php`
   * `public/simulador/binance/api.php`, `public/simulador/binance/checkout.php`
   * `public/assets/js/checkout.js`

---

## 3. Estructura Real de Archivos y Variables de Entorno

### 3.1 Árbol del Proyecto

```text
database/init/
├── 001_schema.sql                  # Esquema completo (13 tablas InnoDB utf8mb4)
└── 002_seed_cursos.sql             # 4 cursos, 12 módulos, 28 lecciones (sin admin fijo ni certificados)

scripts/
└── crear-admin.php                 # CLI exclusiva para crear/promover el primer administrador

storage/                            # FUERA de public/ (bloqueado con Require all denied)
├── .htaccess
└── media/
    ├── demos/                      # guia-estudio-solveit.pdf y leccion-demo.mp4
    └── uploads/                    # Subidas seguras desde el panel admin (gitignored)

src/
├── bootstrap.php                   # Carga .env, salvavidas de claves reales y módulos
├── helpers.php                     # URLs, centavos, safe_next_url, CSP, csv_safe_cell
├── auth.php                        # Sesiones, CSRF, rate_limits, session_version, 2FA admin
├── mailer.php                      # Cliente SMTP nativo + plantillas HTML/texto SolveIT
├── courses.php                     # Consultas preparadas de catálogo, temario e inscripciones
├── media.php                       # Tokens HMAC temporales, realpath() y subida segura
├── orders.php                      # Tabla única ordenes, confirm_paid_order, reconciliación
├── paypal.php                      # PayPal REST v2 (sin reembolsos)
├── stripe.php                      # Stripe Checkout Sessions + verificación Stripe-Signature
├── binance.php                     # Binance Pay v3 (USDT) + BinancePay-Signature-New + query
├── binance_simulator.php           # Simulador RSA-2048 local (solo fuera de producción)
└── admin.php                       # Consultas, filtros, CSV, accesos manuales y auditoría

templates/                          # Incluido en php -l de la CI
├── header.php
├── footer.php
├── admin-nav.php
└── support-cards.php

public/
├── index.php                       # Portada "Cursos SolveIT" + Catálogo limpio
├── curso.php                       # Ficha de curso + Selector Stripe / PayPal / Binance USDT
├── gracias.php                     # Retorno informativo (NO confirma pagos; consulta estado)
├── login.php                       # Inicio de sesión (redirige a 2FA si rol = admin)
├── registro.php                    # Registro con teléfono y rate limit
├── verificar-email.php             # Confirmación de correo (token 24 h) y reenvío POST
├── recuperar.php                   # Solicitud de recuperación (sin enumeración + rate limit)
├── restablecer.php                 # Cambio de clave (1 h, invalida session_version)
├── logout.php                      # Cierre de sesión (solo POST con CSRF)
├── mis-cursos.php                  # Panel privado del estudiante + órdenes recientes
├── aula.php                        # Aula privada con reproductor <video> y PDF protegidos
├── media.php                       # Streaming protegido con HMAC + HTTP 206 Range
├── privacidad.php                  # Política de privacidad
├── garantia.php                    # Política de garantía y acceso (sin reembolsos automáticos)
├── salud.php                       # Chequeo local (404 fuera de APP_ENV=local)
├── api/
│   ├── orders/status.php           # Reconciliación ante cortes de conexión
│   ├── paypal/{create-order,capture-order,webhook}.php
│   ├── stripe/{create-session,webhook}.php
│   └── binance/{create-order,webhook}.php
├── simulador/binance/{api,checkout}.php
├── admin/
│   ├── verificar-2fa.php           # OTP 6 dígitos (5 min, máx. 5 intentos)
│   ├── index.php                   # Resumen operativo y bitácora reciente
│   ├── ordenes.php                 # Listado con filtros por fecha, estado, método y curso
│   ├── orden.php                   # Detalle, reconsulta al proveedor y log de webhooks
│   ├── ordenes-csv.php             # Exportación CSV segura (anti Formula Injection)
│   ├── clientes.php                # Listado y búsqueda de clientes (sin claves ni tarjetas)
│   ├── cliente.php                 # Ficha, otorgar/suspender acceso manual e historial
│   ├── cursos.php                  # Listado y activar/desactivar cursos
│   └── curso-editar.php            # Crear/editar curso, precio, módulos, lecciones y medios
└── assets/
    ├── css/{tokens,styles}.css
    ├── js/{nav,checkout,order-status}.js
    └── img/solveit-logo.jpg        # Optimizado de 191.5 KB a 6.1 KB (-96.8 %)
```

### 3.2 Variables de Entorno (`.env.example`) y Salvavidas (`src/bootstrap.php`)

En `.env.example` se incluye `LANDING_URL=http://localhost:8090` y **únicamente los nombres vacíos** para las credenciales de pasarelas:

* `PAYPAL_MODE=sandbox`, `PAYPAL_CLIENT_ID=`, `PAYPAL_CLIENT_SECRET=`, `PAYPAL_WEBHOOK_ID=`
* `STRIPE_MODE=test`, `STRIPE_PUBLIC_KEY=`, `STRIPE_SECRET_KEY=`, `STRIPE_WEBHOOK_SECRET=`
* `BINANCE_MODE=simulator`, `BINANCE_API_KEY=`, `BINANCE_API_SECRET=`

**Regla en `src/bootstrap.php`:** si `APP_ENV !== 'production'`, la app aborta con HTTP `500` cuando detecta:
* `PAYPAL_MODE !== 'sandbox'`
* `STRIPE_MODE !== 'test'` o claves que inicien con `sk_live_`, `rk_live_` o `pk_live_` (o sin prefijo `sk_test_`/`rk_test_`/`pk_test_`)
* `BINANCE_MODE !== 'simulator'` o claves de Binance no vacías sin prefijo `sim_`

---

## 4. Sistema de Diseño (`landing/styles.css`)

Todos los colores (`19/19`) y tipografías de `public/assets/css/tokens.css` se tomaron literalmente de `landing/styles.css`:

| Grupo | Variables y valores exactos |
| :--- | :--- |
| **Navy** | `#11153A`, `#1A1F50`, `#282E6A`, `#3A4285`, `#0D1033` (footer/títulos) |
| **Cyan** | `#00B0F0`, `#0091C8`, `#7DD8F7`, `#E0F6FD`, `#EEF7FF` |
| **Coral & Estados** | `#FF6B47` (coral), `#FFE4DC` (coral-light), `#F59E0B` (amber), `#10B981` (green) |
| **Neutros** | `#fff`, `#F7F9FD`, `#E4E8F5`, `#3B4068`, `#7880A4` |
| **Tipografías** | `'Sora'` (títulos) y `'Plus Jakarta Sans'` (cuerpo) |

* **Sin estilos inline:** `0` atributos `style=""` en `public/` y `templates/`.
* **Exclusiones deliberadas:** Sin Calendly, cookies de terceros ni widget Solvito en login, checkout o panel.
* **Propuesta en `landing/index.html` (para Khris):** Enlace `Cursos` agregado en navbar (desktop y móvil) y en columna `Recursos` del footer apuntando a `https://cursos.solveitvzla.com`.

---

## 5. Autenticación, Correos, `?next=` y Medios Protegidos

### 5.1 Política de Correos (verificados en Mailpit `http://localhost:8025`)

1. **Verificación de correo electrónico:** Token `random_bytes(32)` guardado como SHA-256 (vence en **24 h**, un solo uso). **Es obligatoria antes de crear cualquier orden de pago** (validado en UI y en servidor).
2. **Correo de confirmación de compra:** Se envía **una única vez** al pasar a `pagada` (`ordenes.correo_compra_enviado_at`), con referencia interna, método, monto/moneda y enlace al aula. Si el SMTP falla, se limpia la marca para permitir reintento en un evento posterior.
3. **Recuperación de contraseña:** Token `random_bytes(32)` (SHA-256, vence en **1 h**, un solo uso). Al restablecer, incrementa `usuarios.session_version` (invalida otras sesiones) y limpia los intentos previos de login del correo.

### 5.2 Límites de Intentos (`rate_limits`)

| Acción | Límite | Ventana |
| :--- | :--- | :--- |
| `login` | 5 fallos por correo o IP | 15 minutos |
| `registro` | 3 por correo / 5 por IP | 60 minutos |
| `recuperar` | 3 por correo / 8 por IP | 15 minutos |
| `reenviar_verificacion` | 3 por usuario / 6 por IP | 15 minutos |
| `admin_2fa` | 5 fallos por admin o IP (invalida el OTP) | 15 minutos |

### 5.3 Validación Estricta de `?next=` (`safe_next_url()`)

Rechaza cadenas vacías o > 500 chars, URLs externas, `//`, `/\`, `\`, `@`, caracteres de control ASCII (`0x00`–`0x1F`, `0x7F`) y variantes codificadas (`%5c`, `%0d%0a`, `%00`) inspeccionando cadena cruda, decodificada y doble decodificada.

### 5.4 Protección de Videos y PDFs (`storage/media/` + `public/media.php`)

* Ningún video o PDF reside en `public/`. `storage/.htaccess` bloquea todo acceso directo con `Require all denied`.
* `public/media.php` valida en cada petición: (1) sesión activa, (2) token HMAC-SHA256 temporal ligado a `session_id() + user_id + leccion_id + tipo + ventana horaria`, (3) inscripción `ACTIVA` en BD (o admin con 2FA activo), y (4) confinamiento `realpath()` dentro de `storage/media/`.
* Libera la sesión (`session_write_close()`) antes de hacer streaming y soporta `HTTP 206 Partial Content` (`Range: bytes=...`).

---

## 6. Pasarelas de Pago y Reconciliación

* **Tabla única `ordenes`:** `id_externo` único global, `referencia` única, `transaccion_externa_id` única por proveedor, `monto_centavos INT UNSIGNED`, `moneda VARCHAR(10)` (`USD` / `USDT`) y estados `pendiente`, `pagada`, `vencida`, `fallida`, `en_disputa`.
* **Stripe (`src/stripe.php`):** Checkout Sessions. `public/api/stripe/webhook.php` verifica `Stripe-Signature`; solo libera el curso con `checkout.session.completed` y `payment_status === 'paid'`; marca `vencida` con `checkout.session.expired` y `en_disputa` con `charge.dispute.created` (buscando por `payment_intent` o `metadata['referencia']`). `/gracias.php` nunca libera cursos.
* **Binance Pay (`src/binance.php` + `src/binance_simulator.php`):** Orden v3 en `USDT`. `process_binance_webhook_payload()` verifica `BinancePay-Signature-New` (RSA-SHA256 vía `/certificates-new`), deduplica el evento y consulta `/v2/order/query`: solo `PAID` con monto y moneda `USDT` exactos libera el curso; `EXPIRED` marca `vencida`. El simulador emula todo el ciclo en local.
* **PayPal (`src/paypal.php`):** Smart Buttons + captura en servidor + webhook `PAYMENT.CAPTURE.COMPLETED` (sin reembolsos).
* **Cortes de conexión:** `public/api/orders/status.php` invoca `reconcile_order_with_provider()`, que consulta al proveedor antes de afirmar que no hubo cargo (en PayPal captura si quedó `APPROVED`; en Stripe detecta `paid` pero espera al webhook firmado; en Binance confirma `PAID` o marca `vencida`).

---

## 7. Resumen del Esquema SQL (`database/init/001_schema.sql`)

Contiene **13 tablas** `InnoDB` `utf8mb4` (el DDL completo ejecutable vive en [database/init/001_schema.sql](database/init/001_schema.sql)):

1. `usuarios` (`telefono`, `rol`, `session_version`, `email_verificado_at`)
2. `email_verificaciones` (hash SHA-256, 24 h)
3. `password_resets` (hash SHA-256, 1 h)
4. `rate_limits` (control unificado por acción, correo/ID e IP)
5. `admin_2fa_codigos` (OTP 6 dígitos SHA-256, 5 min, máx. 5 intentos)
6. `cursos` (`precio_centavos`, `moneda`, `activo`; sin certificados ni destacado)
7. `curso_modulos`
8. `curso_lecciones` (`video_archivo`, `pdf_titulo`, `pdf_archivo`; sin vista previa)
9. `ordenes` (**tabla única** con `id_externo UNIQUE`, `moneda VARCHAR(10)` y 5 estados)
10. `inscripciones` (`orden_id`, `origen`, `estado ACTIVA|SUSPENDIDA`, `motivo`, `admin_id`)
11. `webhook_eventos` (`UNIQUE(proveedor, evento_id)`)
12. `leccion_progreso`
13. `admin_auditoria` (registro inmutable de acciones del administrador)

---

## 8. Matriz de Verificación QA (Sin `QA-11`)

| ID | Caso de Prueba | Resultado Esperado |
| :--- | :--- | :--- |
| **QA-01** | Arranque limpio, `/salud.php` y bloqueo de claves reales | `"ok": true`; `.env` bloqueado; rechaza claves live de PayPal/Stripe/Binance fuera de `production`. |
| **QA-02** | Paridad visual y portada | Colores y fuentes exactos de `landing/styles.css`; conserva `"Cursos SolveIT"`. |
| **QA-03** | Registro (con teléfono), verificación de correo y rate limit | Correo recibido en Mailpit; bloquea compras sin correo verificado. |
| **QA-04** | Rate limiting en login, registro y recuperación | Bloqueo temporal tras exceder intentos; mensaje genérico en login. |
| **QA-05** | Recuperación de contraseña | Token 1 h un solo uso; incrementa `session_version` y cierra sesiones previas. |
| **QA-06** | Protección `?next=` | Rechaza dominios externos, `//`, `\`, `%5c` y caracteres de control. |
| **QA-07** | Manipulación de precio en cliente | El servidor lee el precio de BD y valida monto y moneda al confirmar. |
| **QA-08** | Compra con PayPal Sandbox | Orden creada, capturada (`COMPLETED`), correo de compra y acceso en `/aula.php`. |
| **QA-09** | Idempotencia | Avisos/webhooks repetidos no duplican inscripciones ni correos. |
| **QA-10** | Protección de aula, videos y PDFs | `/aula.php` y `/media.php` responden `403` sin sesión/compra o con token inválido. |
| **QA-12** | Pipeline CI en GitHub | `gitleaks`, `php -l` (`public src templates scripts`) y `/salud.php` en verde. |
| **QA-13** | Stripe Checkout + `charge.dispute.created` | `/gracias.php` no libera acceso; webhook firmado con `paid` activa; disputa marca `en_disputa`. |
| **QA-14** | Binance Pay (USDT) simulador | Firma `BinancePay-Signature-New` + consulta `PAID` liberan; `EXPIRED` marca `vencida`. |
| **QA-15** | Corte de conexión en checkout | Consulta al proveedor (`/api/orders/status.php`) antes de afirmar que no hubo cargo. |
| **QA-16** | Panel Admin (`/admin/`) | Primer admin solo CLI, 2FA, sesión 15 min, filtros/CSV seguro, CRUD cursos/lecciones y acceso manual con motivo y bitácora. |
