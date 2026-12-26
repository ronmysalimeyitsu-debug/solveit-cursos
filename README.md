# Cursos SolveIT

Módulo de cursos para solveitvzla.com: catálogo, cuentas con verificación de correo y límites de intentos, pagos con **Stripe Checkout Sessions**, **PayPal Smart Buttons** y **Binance Pay API v3 (USDT)**, multimedia protegida fuera de `public/`, panel de administración con **2FA** y **Estudio de Demo Interactiva con simuladores locales (`/simulador/`)**.

**Si eres el pasante, lee primero [GUIA-PASANTE.md](GUIA-PASANTE.md).**

## Requisitos

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (Windows o Mac) o Docker Engine (Linux)
- Git
- Un editor, por ejemplo VS Code

No hace falta instalar PHP ni MySQL. Corren dentro de Docker con las mismas versiones del hosting: PHP 8.3 y MariaDB 11.4.

## Arrancar en local

```
git clone https://github.com/ronmysalimeyitsu-debug/solveit-cursos.git
cd solveit-cursos
cp .env.example .env
docker compose up -d --build
```

Luego abre http://localhost:8080/salud.php. Debe responder `"ok": true`. Si `paypal_credenciales` dice `faltan`, sigue la sección de PayPal más abajo.

| Qué | Dónde | Notas |
|---|---|---|
| El módulo de cursos | http://localhost:8080 | Los cambios en el código se ven al recargar, sin reiniciar nada |
| Panel de administración | http://localhost:8080/admin/ | Requiere rol `admin` (creado solo por CLI) + código 2FA en Mailpit |
| Simulador Binance Pay (USDT) | Solo local (`BINANCE_MODE=simulator`) | Se abre automáticamente al elegir pagar en USDT en `/curso.php` |
| Estudio de Demo / Simuladores | http://localhost:8080/simulador/ | Solo local (`APP_ENV=local`): Stripe, PayPal, Binance y bandeja de correo |
| Réplica de solveitvzla.com | http://localhost:8090 | La landing actual, para ver cómo encaja el módulo. Chat y analíticas desactivados. Ver [landing/LEEME.md](landing/LEEME.md) |
| Correos enviados | http://localhost:8025 | Mailpit: todo correo que envíe la app cae aquí, nada sale a internet |
| Base de datos (web) | http://localhost:8081 | Adminer. Servidor `db`, usuario y clave los de tu `.env` |
| Base de datos (programa) | `localhost:3307` | Para HeidiSQL, DBeaver, etc. |

### Crear el primer administrador (solo CLI, nunca por la web)

```bash
docker compose exec app php scripts/crear-admin.php admin@example.com "Admin SolveIT"
```

Al iniciar sesión en `/login.php`, recibirás el código 2FA de 6 dígitos en Mailpit (`http://localhost:8025`).

## Demo rápida en Windows sin Docker (Simuladores 100% locales)

Si quieres probar o presentar el proyecto sin cuentas externas ni Docker (usando `E:\xampp` en modo aislado sin modificar su configuración global):

1. Haz doble clic en **`INICIAR-DEMO.bat`** (o ejecuta `pwsh -File scripts/iniciar-pruebas-locales.ps1 -OpenBrowser`).
2. Se abrirá automáticamente **`http://localhost:8080/simulador/`** con botones de 1 clic para reiniciar la demo, probar bloqueo sin verificar correo, pagar con los simuladores de Stripe / PayPal / Binance Pay (USDT) y entrar al Panel Admin con 2FA usando la bandeja local `http://localhost:8080/simulador/correos.php`.
3. Para ejecutar las 57 pruebas automatizadas E2E:

```powershell
& "E:\xampp\php\php.exe" -n -c "storage/local_runtime/php.ini" "scripts/probar-simuladores.php"
```

4. Para apagar los servidores locales, haz doble clic en **`DETENER-DEMO.bat`** (o ejecuta `pwsh -File scripts/detener-pruebas-locales.ps1`).

## Comandos útiles

| Para | Comando |
|---|---|
| Ver errores de PHP y Apache | `docker compose logs -f app` |
| Instalar una librería (consulta antes) | `docker compose exec app composer require vendor/paquete` |
| Abrir una consola dentro de la app | `docker compose exec app bash` |
| Apagar todo | `docker compose down` |
| Apagar y **borrar** la base local | `docker compose down -v` |

Al volver a levantar después de `down -v`, se ejecutan de nuevo los `.sql` de `database/init/`.

## PayPal sandbox (pagos de prueba)

1. Entra a https://developer.paypal.com con **tu propia** cuenta de PayPal. No uses la de SolveIT.
2. Ve a *Apps & Credentials*, pestaña **Sandbox**, y crea una app.
3. Copia el *Client ID* y el *Secret* a `PAYPAL_CLIENT_ID` y `PAYPAL_CLIENT_SECRET` de tu `.env`.
4. En *Testing Tools* → *Sandbox Accounts* tienes una cuenta "Personal". Con ella compras en tus pruebas. Es dinero falso.

URL de la API en sandbox: `https://api-m.sandbox.paypal.com`. La compra completa (crear orden, aprobar y capturar) funciona en `localhost` sin nada extra. Solo los **webhooks** necesitan una URL pública; ver [GUIA-PASANTE.md](GUIA-PASANTE.md#pagos).

`PAYPAL_MODE` debe quedarse en `sandbox`. La app se niega a arrancar con otro valor fuera de producción.

## Estructura

```
public/          raíz web: lo único que el navegador puede pedir
src/             código PHP. bootstrap.php da env(), db() y e()
database/init/   SQL que crea las tablas
landing/         réplica de solveitvzla.com (solo local, nunca se publica)
scripts/         actualizar-landing.sh regenera la réplica
docker/          imagen local de PHP + Apache
.github/         CI (gitleaks + prueba del entorno) y plantilla de PR
```

Cada archivo de `public/` empieza con `require __DIR__ . '/../src/bootstrap.php';`.

## CI

En cada pull request, GitHub Actions:

- busca claves subidas por error en todo el historial (gitleaks);
- levanta este mismo `docker compose`, revisa la sintaxis PHP, prueba `/salud.php` y confirma que `.env` no se puede descargar por web.

Si falla, el PR muestra en rojo qué paso falló.

---

## Publicación en Hostinger (solo Khris)

**Actualizar la réplica** cuando cambie la landing (desde Git Bash):

```
scripts/actualizar-landing.sh "/e/Users/Khristhopher/Respaldo Formateo/Proyectos/SolveIT Landing"
```

Copia solo los archivos versionados, desactiva el chat y Clarity, y falla si queda alguna llamada a servicios reales. `landing/` queda fuera de `public/`, así que nunca se publica en el subdominio.

**Sitio de pruebas** (por ejemplo `cursos-dev.solveitvzla.com`):

- Crear el subdominio en hPanel con su propia base de datos y la versión 8.3 de PHP.
- Conectar el despliegue Git de hPanel a la rama `main` de este repo, con despliegue automático.
- La raíz web del subdominio debe apuntar a la carpeta `public/` del repo. Si queda apuntando a la raíz del repo, el `.htaccess` de la raíz bloquea todo lo que no sea `public/`.
- Crear a mano el `.env` del servidor en la raíz del repo, fuera de `public/`, con `APP_ENV=staging`, los datos de la base de pruebas y claves **sandbox** de una app de PayPal Developer de Khris.
- Protegerlo con contraseña desde hPanel para que Google no lo indexe.

**Producción** (por ejemplo `cursos.solveitvzla.com`):

- El despliegue es **manual**. Nunca automático desde este repo: en el plan gratuito de GitHub no se puede impedir que un colaborador haga push a `main`.
- `.env` con `APP_ENV=production`, `PAYPAL_MODE=live` y las claves live. Esas claves solo viven en ese archivo del servidor.
- Los `.sql` nuevos de `database/init/` se ejecutan en phpMyAdmin antes de publicar el código que los usa.
- Si el proyecto usa Composer: correr `composer install --no-dev` por SSH después de cada despliegue.
