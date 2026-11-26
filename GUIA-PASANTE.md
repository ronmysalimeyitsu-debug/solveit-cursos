# Guía para el pasante: módulo de cursos

Bienvenido. Esta guía explica cómo trabajar en este repo, qué accesos tienes y qué reglas no se negocian. Léela completa antes de tu primer commit. Para levantar el proyecto, sigue el [README](README.md).

## Qué vas a construir

Un módulo de cursos para solveitvzla.com:

- Catálogo de cursos y una página por curso.
- Registro, inicio de sesión y recuperación de contraseña.
- Compra con PayPal.
- Acceso al contenido solo para quien compró el curso.

El alcance final y el orden de prioridades los define Khris. Si tienes dudas, pregunta antes de construir.

**Tecnología:** PHP 8.3 y MariaDB, sin Node.js en el servidor, porque debe correr en el hosting compartido de Hostinger. Puedes usar Composer, pero consulta antes de agregar cada librería: cada una es algo más que mantener y desplegar.

## La landing en tu computadora

Al levantar el entorno tienes dos sitios:

- http://localhost:8090 es una **réplica de solveitvzla.com** tal como está hoy: la portada, el blog, los estilos y el menú. Úsala para que el módulo se vea y se sienta igual que el sitio (colores, tipografías, header y footer) y para ver por dónde entra el usuario a los cursos.
- http://localhost:8080 es **el módulo de cursos**: tu trabajo.

La réplica es de solo consulta. El chat responde un simulador y las analíticas están apagadas, así que puedes probar sin miedo: nada llega a Kommo ni a las métricas reales. Siguen siendo reales los enlaces a WhatsApp, Instagram y Calendly; no agendes citas de prueba.

Si el módulo necesita un cambio en la landing, por ejemplo agregar "Cursos" al menú o un botón en la portada, pruébalo en `landing/` y descríbelo en el PR. Khris lo aplica en el sitio real. La carpeta se regenera completa cada vez que se actualiza la réplica, así que no guardes ahí trabajo que no esté en un PR.

## Cómo trabajas

1. **Todo se desarrolla y se prueba en tu computadora**, con el entorno de Docker del README. Nada se prueba directamente en el hosting.
2. Crea una rama por tarea: `git switch -c login`.
3. Cuando funcione en local, abre un *pull request* hacia `main` y llena la plantilla. Incluye los pasos para que Khris lo pruebe.
4. GitHub corre la CI. Si sale en rojo, arréglalo antes de pedir revisión.
5. Khris revisa y une el PR. Desde `main` se publica solo en el **sitio de pruebas**.
6. A **producción** solo publica Khris.

**Nunca hagas push directo a `main`.** En este plan de GitHub no se puede bloquear, así que es una regla de confianza.

## Qué accesos tienes

| Tienes | No tienes, y no te hace falta |
|---|---|
| Este repo en GitHub | El repo y el hosting de solveitvzla.com |
| Tu entorno local: base de datos y bandeja de correo de prueba | Hostinger, el DNS y el dominio |
| Tu propia cuenta de PayPal Developer, en modo sandbox | La cuenta real de PayPal de SolveIT y sus claves |
| El sitio de pruebas, para ver tus cambios ya publicados | Datos de clientes, Kommo, n8n y los correos de la empresa |

Si para una tarea crees que necesitas algo de la columna derecha, pídeselo a Khris y explica para qué. Casi siempre existe una alternativa de prueba.

## Reglas de seguridad

### Claves y secretos

- Las claves van en `.env`, que nunca se sube al repo.
- Si una clave llega a un commit, sigue en el historial aunque la borres después. **Avísale a Khris de inmediato** para cambiarla. No intentes taparlo con `git push --force`.
- La CI revisa cada push con gitleaks. Si encuentra un secreto, falla.
- No pegues tu `.env`, claves ni datos de clientes en ChatGPT, Claude u otra IA.
- Las contraseñas se comparten por gestor de contraseñas, no por WhatsApp ni por correo.

### Cuentas y login

- Contraseñas solo con `password_hash()` y `password_verify()`. Nunca MD5, SHA1 ni cifrado hecho a mano.
- Después de un login correcto, llama a `session_regenerate_id(true)`.
- Limita los intentos fallidos, por ejemplo 5 cada 15 minutos por correo y por IP.
- Mensaje de error genérico, "correo o contraseña incorrectos", para no revelar qué correos existen.
- Recuperación de contraseña: genera un token con `random_bytes()`, de un solo uso y que venza en 1 hora. En la base guarda solo su hash.
- Prueba los correos de registro y recuperación en Mailpit (http://localhost:8025).

### Base de datos y HTML

- SQL solo con sentencias preparadas: `db()->prepare('SELECT * FROM cursos WHERE id = ?')`. Nunca metas variables dentro del texto del SQL.
- Todo lo que venga del usuario o de la base se imprime con `e()`.
- Todo formulario que cambie datos (POST) lleva token CSRF.
- Las páginas privadas (curso comprado, panel) verifican la sesión y el permiso **en el servidor**, en cada petición. Ocultar un botón no protege nada.

### Pagos

El navegador no es de confianza. Cualquiera puede abrir `/gracias.php?pagado=1` o cambiar el precio en el HTML. Por eso el flujo es así:

1. **El servidor crea la orden** en PayPal (`POST /v2/checkout/orders`) con el precio leído de la base de datos. Nunca uses el precio que manda el formulario.
2. El comprador aprueba el pago en la ventana de PayPal.
3. **El servidor captura la orden** (`POST /v2/checkout/orders/{id}/capture`) y verifica tres cosas: que el estado sea `COMPLETED`, que el monto y la moneda coincidan con el precio del curso, y que la orden sea del usuario que inició la compra.
4. Solo entonces registra la compra y libera el curso. Guarda el ID de la orden con índice `UNIQUE` para que el mismo pago no se procese dos veces.
5. **Webhooks** de PayPal (`PAYMENT.CAPTURE.COMPLETED` y `PAYMENT.CAPTURE.REFUNDED`) como respaldo, verificando la firma con la API de PayPal. Un reembolso le quita el acceso al curso.

Los pasos 1 a 4 se prueban completos en `localhost` con tu sandbox. El paso 5 necesita una URL pública: pruébalo en el sitio de pruebas o con un túnel temporal (`cloudflared tunnel --url http://localhost:8080`) y apágalo al terminar.

Nunca guardes ni registres en logs datos de tarjetas. De eso se encarga PayPal.

### Datos de prueba

Solo datos inventados, con correos como `prueba1@example.com`. Nunca uses datos de clientes reales, ni siquiera "para probar rápido".

## Antes de pedir revisión

Repasa la checklist de la plantilla del PR. Lo que más se suele olvidar:

- probar desde cero: `docker compose down -v`, luego `docker compose up -d` y repetir el flujo;
- incluir el `.sql` cuando agregas o cambias tablas;
- explicar en el PR cómo probarlo.

## Al terminar la pasantía

Khris quitará tu acceso al repo. Borra tu `.env` local y, si ya no la usas, la app sandbox de PayPal. Todo el trabajo queda en este repo.
