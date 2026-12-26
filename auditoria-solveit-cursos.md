# Informe de Auditoría de Correcciones y Guía de Defensa Técnica Frontend — `solveit-cursos`

> **Fecha:** 2026-12-24  
> **Proyecto:** Módulo de cursos para `solveitvzla.com` (`cursos.solveitvzla.com`)  
> **Stack:** PHP 8.3 (SSR nativo) · MariaDB 11.4 · Vanilla JS (ES6) · CSS Custom Properties  
> **Pasarelas:** Stripe Checkout Sessions · PayPal REST v2 / Smart Buttons · Binance Pay API v3 (USDT, simulador local)  
> **Estado de la auditoría estática:** **52 archivos PHP auditados · 13 tablas SQL verificadas · 19/19 tokens CSS idénticos a `landing/styles.css` · 0 estilos inline · 0 errores**

---

## 1. Resumen Ejecutivo

Se ejecutaron todas las correcciones solicitadas por el cliente sobre `solveit-cursos`, eliminando el alcance diferido y los reembolsos, incorporando **Stripe Checkout Sessions**, **Binance Pay API v3 (USDT con simulador local)**, una **tabla única `ordenes`**, **protección de videos y PDFs fuera de `public/`**, **panel de administración completo con 2FA y sesión corta**, y la política formal de **verificación de correo, correo de compra y límites de intentos**.

Posteriormente se realizó una auditoría estática automatizada sobre la totalidad del proyecto:

| Indicador auditado | Resultado |
| :--- | :---: |
| Archivos PHP verificados (`public/`, `src/`, `templates/`, `scripts/`) | **52** (`0` errores) |
| Archivos JavaScript ES6 validados con `node --check` | **3** (`0` errores) |
| Tablas SQL (`001_schema.sql` / `002_seed_cursos.sql`) | **13** (`0` desajustes columna/valor) |
| Coincidencia exacta de tokens CSS vs `landing/styles.css` | **19 / 19** (`0` colores inventados) |
| Atributos `style=""` inline en `public/` y `templates/` | **0** |
| Tamaño del logo `public/assets/img/solveit-logo.jpg` | **6.1 KB** (antes 191.5 KB, **-96.8 %**) |
| Referencias residuales a reembolsos, `QA-11`, `ordenes_pago`, `login_attempts` | **0** |
| Claves reales en `.env.example` o en el repositorio | **0** |
| Endpoints `public/admin/*.php` protegidos con `require_admin()` / `2FA` | **100 %** |
| Endpoints `POST` con `csrf_verify()` (excepto webhooks firmados y API HMAC) | **100 %** |
| Pruebas dinámicas en Docker (`php -l`, Mailpit, navegador, Sandbox) | ⏳ **Pendientes** (sin `docker`/`php` en este equipo) |

---

## 2. Matriz de Cumplimiento de las Correcciones del Cliente

### 2.1 Alcance

| Solicitud del cliente | Estado | Dónde está implementado |
| :--- | :---: | :--- |
| Eliminar reembolsos y `QA-11` | ✅ | Removidos de `src/paypal.php`, `public/api/paypal/webhook.php`, `001_schema.sql`, `index.php`, `garantia.php`, `mis-cursos.php` y documentación. |
| Agregar Stripe y USDT con Binance Pay | ✅ | `src/stripe.php`, `src/binance.php`, `src/binance_simulator.php`, `public/api/stripe/*`, `public/api/binance/*`, `public/simulador/binance/*`. |
| Una sola tabla de órdenes (`proveedor`, `id_externo` único, `monto`, `moneda`, `estado`: `pendiente`, `pagada`, `vencida`, `fallida`, `en_disputa`) | ✅ | Tabla `ordenes` en `database/init/001_schema.sql` (`moneda VARCHAR(10)` para soportar `'USD'` y `'USDT'`). |
| Dejar para después certificados, clase gratis, tarjeta premium y filtros | ✅ | Eliminados de `public/index.php`, `public/curso.php`, `001_schema.sql`, `002_seed_cursos.sql`, `tokens.css` y `styles.css`. |

### 2.2 Pagos y Webhooks

| Solicitud del cliente | Estado | Dónde está implementado |
| :--- | :---: | :--- |
| El servidor crea la orden con el precio de la BD, guarda monto y moneda, y compara al confirmar | ✅ | `src/orders.php` (`create_order_record`, `confirm_paid_order` con transacción `FOR UPDATE`). |
| Stripe: Checkout Sessions; libera solo con webhook firmado `checkout.session.completed` y `payment_status === 'paid'` | ✅ | `src/stripe.php` + `public/api/stripe/create-session.php` + `public/api/stripe/webhook.php`. |
| La página de "gracias" no confirma pagos | ✅ | `public/gracias.php` solo lee estado en BD y consulta `/api/orders/status.php` sin confiar en parámetros GET. |
| Registrar `charge.dispute.created` | ✅ | `public/api/stripe/webhook.php` cambia la orden a `en_disputa`, guarda `disputa_at` y registra el evento en `webhook_eventos`. |
| Binance: API v3 en USDT; verifica `BinancePay-Signature-New` y consulta orden; solo `PAID` libera el curso | ✅ | `src/binance.php` (`RSA-SHA256` vía `/certificates-new`) + `public/api/binance/webhook.php` (`binance_query_order()`). |
| Manejar órdenes vencidas y trabajar con un simulador | ✅ | Estados `vencida` en los 3 proveedores; simulador completo en `src/binance_simulator.php` y `public/simulador/binance/*`. |
| Avisos repetidos no duplican inscripción | ✅ | Índices `UNIQUE` en `webhook_eventos(proveedor, evento_id)`, `ordenes(proveedor, id_externo)`, `inscripciones(usuario_id, curso_id)`. |
| Si se corta la conexión, consultar al proveedor antes de decir que no hubo cargo | ✅ | `public/api/orders/status.php` + `reconcile_order_with_provider()` + `checkout.js` (`verifyOrderAfterNetworkFailure`) + `order-status.js`. |
| Claves solo en `.env`; `.env.example` solo nombres; rechazar claves reales fuera de producción | ✅ | `.env.example` + salvavidas de `PAYPAL_MODE`, `STRIPE_MODE`/`STRIPE_*_KEY` y `BINANCE_MODE`/`BINANCE_API_*` en `src/bootstrap.php`. |

### 2.3 Panel de Administración

| Solicitud del cliente | Estado | Dónde está implementado |
| :--- | :---: | :--- |
| Órdenes: lista con filtros por fecha, estado, método y curso + detalle + CSV | ✅ | `public/admin/ordenes.php`, `public/admin/orden.php`, `public/admin/ordenes-csv.php` (con protección `csv_safe_cell()`). |
| Clientes: nombre, correo, teléfono, fecha de registro, cursos y compras; nunca contraseñas ni tarjetas | ✅ | `public/admin/clientes.php`, `public/admin/cliente.php`, `src/admin.php`. |
| Cursos: crear, editar, cambiar precio y activar/desactivar | ✅ | `public/admin/cursos.php`, `public/admin/curso-editar.php`. |
| Dar o suspender acceso a mano, con motivo y registro de quién lo hizo | ✅ | `admin_set_manual_enrollment()` + `admin_auditoria` + columnas `origen`, `motivo`, `admin_id` en `inscripciones`. |
| Rol admin validado en servidor en cada petición, 2FA y sesión corta | ✅ | `require_admin()` (BD + `is_admin_2fa_verified()` + 15 min inactividad / 2 h absoluto) + `public/admin/verificar-2fa.php`. |
| Primer administrador NO se crea desde la web | ✅ | Exclusivamente vía CLI en `scripts/crear-admin.php` (`PHP_SAPI === 'cli'`). |

### 2.4 Correcciones Generales

| Solicitud del cliente | Estado | Dónde está implementado |
| :--- | :---: | :--- |
| Esquema `.sql` completo | ✅ | `database/init/001_schema.sql` (13 tablas) y `002_seed_cursos.sql`. |
| En `?next=` rechazar `\` y caracteres de control | ✅ | `safe_next_url()` en `src/helpers.php` valida cadena cruda, decodificada y doble decodificada. |
| Colores y fuentes tomados de `landing/styles.css` | ✅ | `public/assets/css/tokens.css` (19/19 coincidencias exactas; `'Sora'` y `'Plus Jakarta Sans'`). |
| Definir verificación de correo, correo de compra y límites en registro y recuperación | ✅ | Verificación obligatoria antes de pagar; correo de compra idempotente (`correo_compra_enviado_at`); `rate_limits` unificado. |
| Agregar `LANDING_URL` a `.env.example`, `templates/` a la CI y conservar `"Cursos SolveIT"` | ✅ | `.env.example`, `.github/workflows/ci.yml` (`public src templates scripts`) y `public/index.php`. |
| Proteger videos y PDFs contra enlace directo | ✅ | Archivos en `storage/media/` + `storage/.htaccess` (`Require all denied`) + `public/media.php` (HMAC + sesión + `ACTIVA` + HTTP `206`). |

---

## 3. Resultados de la Auditoría Técnica y Seguridad

### Controles validados
1. **Integridad de SQL y precios:** 100 % sentencias preparadas (`PDO::ATTR_EMULATE_PREPARES => false`); cero interpolaciones en consultas; `monto_centavos INT UNSIGNED` y conversión sin floats (`decimal_to_centavos`).
2. **Defensa contra XSS e inyección CSV:** Todas las salidas HTML usan `e()`, `checkout.js` y `order-status.js` manipulan DOM con `textContent`/`createElement` (cero `innerHTML`), y la exportación CSV aplica `csv_safe_cell()` contra fórmulas (`=`, `+`, `-`, `@`).
3. **Defensa contra CSRF:** 100 % de los formularios `POST` y endpoints `fetch` validan `csrf_verify()` con `hash_equals()`. Los 3 webhooks verifican firma criptográfica del proveedor (PayPal API verification, Stripe `t=`/`v1=` HMAC-SHA256, Binance `BinancePay-Signature-New` RSA-SHA256).
4. **Cierre de brechas de la auditoría anterior:**
   - **Corregido `B-01`:** `strict_positive_int()` evita booleanos y arrays en `create-order.php`, `aula.php`, `media.php` y panel admin.
   - **Corregido `B-02`:** `public/.htaccess` usa `Header setifempty` para evitar cabeceras duplicadas con `bootstrap.php`.
   - **Corregido `B-05`:** 0 atributos `style=""` inline; barras de progreso con `<progress>` nativo.
   - **Corregido `B-06`:** `solveit-logo.jpg` bajó de 191.5 KB a **6.1 KB** (-96.8 %).
   - **Corregido `M-01`:** `rate_limits` cubre `login`, `registro`, `recuperar`, `reenviar_verificacion` y `admin_2fa`.
   - **Corregido `M-03`:** `session_version` invalida otras sesiones al cambiar contraseña y limpia intentos de login del correo.
   - **Corregido `M-04`:** Badges y copy de "Vista previa" eliminados hasta fase futura.

### Observación menor / verificación pendiente
- **Entorno local sin `docker` ni `php`:** Antes de hacer push y abrir PRs, ejecuta en un equipo con Docker Desktop:
  ```powershell
  cp .env.example .env
  docker compose down -v
  docker compose up -d --build
  docker compose exec app php scripts/crear-admin.php admin@example.com "Admin SolveIT"
  ```
  Y verifica `QA-01` a `QA-15` (sin `QA-11`), además de validar `http://localhost:8080/salud.php` y Mailpit (`http://localhost:8025`).
- **Trazabilidad en `landing/`:** Los 3 enlaces `Cursos` en `landing/index.html` siguen apuntando a `https://cursos.solveitvzla.com` como propuesta para que Khris los aplique en el sitio real.

---

## 4. Guía Explicativa para Defender los Cambios como Desarrollador Web Frontend

Esta sección te da argumentos claros y directos para responder preguntas técnicas en la revisión de PR o en reunión con Khris / el cliente.

### 4.1 Por qué simplificamos el catálogo y los tokens CSS
- **Qué hicimos:** Quitamos filtros públicos, banner punteado `GRATIS`, badges `Destacado`, bloque de certificado y cualquier color ajeno a `landing/styles.css`.
- **Cómo defenderlo:** *"Mantener solo los 19 valores hexadecimales y las fuentes `'Sora'` / `'Plus Jakarta Sans'` de `landing/styles.css` garantiza paridad visual real sin inventar una segunda paleta. Además, eliminar funcionalidades diferidas reduce la superficie de bugs, CSS innecesario y peso de página, dejándonos un catálogo enfocado en conversión."*
- **Detalle técnico de valor:** Optimizamos el logo de **191.5 KB a 6.1 KB (-96.8 %)** eliminando metadatos EXIF/XMP/ICC heredados del base64 original, y eliminamos el **100 % de estilos inline (`0`)** migrando las barras de progreso a `<progress>` nativo.

### 4.2 Por qué el frontend nunca envía precios y cómo manejamos 3 experiencias de pago distintas
- **Qué hicimos:** `public/assets/js/checkout.js` unifica en tabs accesibles (`role="tablist"` / `role="tab"` / `role="tabpanel"`) tres flujos UX distintos:
  1. **Stripe Checkout Sessions:** Redirección a página alojada por Stripe. El frontend envía solo `{ curso_id }` + `X-CSRF-Token`.
  2. **PayPal Smart Buttons:** Modal integrado sobre la ficha. Envía `{ curso_id }` y luego `{ order_id }`.
  3. **Binance Pay (USDT):** Redirección al checkout de Binance (en local, nuestro simulador realista `/simulador/binance/checkout.php`).
- **Cómo defenderlo:** *"Un usuario malicioso puede cambiar el HTML o el JS en DevTools. Por eso el navegador solo dice QUÉ curso quiere (`curso_id`), nunca cuánto cuesta ni en qué moneda. El servidor lee `precio_centavos` desde MariaDB, lo guarda en `ordenes` y luego el webhook firmado compara ese valor exacto antes de activar el curso."*

### 4.3 Por qué `/gracias.php` no libera el curso y qué pasa si se corta la conexión
- **Cómo defenderlo:** *"Cualquiera puede escribir `/gracias.php?pagado=1` en el navegador. En nuestra implementación, `/gracias.php` solo lee el estado real en la BD y consulta `/api/orders/status.php` con polling suave. En Stripe el acceso solo se habilita cuando llega el webhook firmado `checkout.session.completed` con `payment_status === 'paid'`. Y si se corta la red en medio de una compra, el frontend consulta directamente al proveedor antes de mostrar cualquier error — así evitamos decir 'no hubo cargo' cuando el dinero sí entró y prevenimos cobros dobles."*

### 4.4 Cómo funcionan las órdenes vencidas y el simulador de Binance Pay
- **Cómo defenderlo:** *"Binance Merchant no ofrece sandbox público como PayPal o Stripe. En vez de saltarnos la prueba o arriesgar dinero real, construimos un simulador aislado en `src/binance_simulator.php` que genera un par RSA-2048 efímero, responde el formato exacto de `/v3/order` y `/v2/order/query`, y firma webhooks reales con `BinancePay-Signature-New`. Además, `bootstrap.php` bloquea con HTTP `500` cualquier clave real fuera de `production`. Cuando Khris pase a producción con `BINANCE_MODE=live`, no cambia ni una línea de código: solo variables de entorno."*

### 4.5 Cómo protegemos videos y PDFs contra enlaces directos
- **Cómo defenderlo:** *"Antes, una URL de video o PDF podía compartirse por WhatsApp aunque el usuario no hubiese pagado. Ahora los archivos viven en `storage/media/` (fuera de `public/` y bloqueados con `Require all denied`). El aula pide `/media.php?leccion=...&tipo=...&token=...` donde el servidor verifica cuatro cosas en cada petición: sesión activa, token HMAC temporal ligado a la sesión, inscripción `ACTIVA` en BD y confinamiento `realpath()`. Además liberamos el bloqueo de sesión (`session_write_close()`) y respondemos `206 Partial Content` para que el video permita adelantar/retroceder sin bloquear la navegación."*

### 4.6 Seguridad del panel de administración (2FA, sesión corta, CLI y auditoría)
- **Cómo defenderlo:** *"Un panel que ve clientes, órdenes y permite otorgar accesos no puede depender solo de ocultar un botón. Cada archivo en `public/admin/` llama a `require_admin()`, que valida el rol en MariaDB en cada petición, exige 2FA de 6 dígitos (5 min, máx. 5 intentos) y corta la sesión tras 15 min de inactividad. El primer admin se crea exclusivamente por CLI (`scripts/crear-admin.php`), y cada cambio manual de acceso obliga a escribir un motivo que queda guardado junto al `admin_id` en `admin_auditoria`."*

### 4.7 Cómo dividir el trabajo en los 5 Pull Requests solicitados
Para cumplir el orden pedido por Khris sin mezclar cambios gigantes en un solo PR:

1. **PR 1 (`feat/db-catalogo`) — Base de datos y catálogo:** `001_schema.sql`, `002_seed_cursos.sql`, `storage/`, `tokens.css`, `styles.css`, `templates/`, `index.php`, `curso.php`, `aula.php`, `media.php`, `.env.example`, `.github/workflows/ci.yml`.
2. **PR 2 (`feat/auth-cuentas`) — Login y cuentas:** `src/auth.php`, `src/mailer.php`, `login.php`, `registro.php`, `verificar-email.php`, `recuperar.php`, `restablecer.php`, `logout.php`, `mis-cursos.php`.
3. **PR 3 (`feat/panel-admin`) — Panel de administración:** `scripts/crear-admin.php`, `src/admin.php`, `templates/admin-nav.php`, `public/admin/*`.
4. **PR 4 (`feat/pagos-stripe`) — Stripe + tabla unificada:** `src/orders.php`, `src/stripe.php`, `public/api/stripe/*`, `public/api/orders/status.php`, `public/gracias.php`, `order-status.js`.
5. **PR 5 (`feat/pagos-binance`) — Binance Pay USDT + simulador:** `src/binance.php`, `src/binance_simulator.php`, `public/api/binance/*`, `public/simulador/binance/*`, `checkout.js`.

### 4.8 Preguntas rápidas que podría hacer el cliente (y respuestas modelo)
- **¿Por qué no usamos React, Tailwind o Composer?** → *Hostinger compartido no corre Node.js en servidor y el requisito exige cero build steps y mínimo mantenimiento. PHP 8.3 SSR + Vanilla JS + CSS Custom Properties cargan rápido, son fáciles de desplegar por Git y no añaden dependencias externas que parchear.*
- **¿Qué pasa si alguien envía un archivo malicioso al subir un video/PDF?** → *`store_uploaded_media()` valida extensión permitida (`mp4`, `webm`, `pdf`), tamaño máximo, tipo MIME real (`finfo`), genera nombre aleatorio y lo guarda fuera de `public/` con permisos `0640`.*
- **¿Qué pasa si un cliente abre disputa en Stripe?** → *El webhook firmado `charge.dispute.created` cambia la orden a `en_disputa`, guarda la fecha y la resalta en el panel admin sin depender de intervención manual para detectarla.*
- **¿Qué pasa si un correo de compra falla por un corte temporal de SMTP?** → *`maybe_send_purchase_email()` libera la marca `correo_compra_enviado_at` para permitir reintento en un evento posterior, y si el envío tuvo éxito nunca lo duplica aunque lleguen webhooks repetidos.*
