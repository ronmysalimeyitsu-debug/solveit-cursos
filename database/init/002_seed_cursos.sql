-- Datos de ejemplo del catálogo de cursos SolveIT.
-- No contiene datos de clientes reales, certificados ni cuentas administradoras fijas.

SET NAMES utf8mb4;

INSERT INTO cursos (
  id, slug, titulo, subtitulo, descripcion, categoria, nivel, duracion,
  precio_centavos, moneda, activo, beneficios
) VALUES
(
  1,
  'ia-chatgpt-para-empresas',
  'IA y ChatGPT Aplicado a Negocios',
  'Automatiza tareas operativas, redacta propuestas y capacita a tu equipo con prompts profesionales.',
  'Un programa práctico pensado para dueños de negocio, equipos comerciales y operativos que desean integrar inteligencia artificial generativa en su día a día sin necesidad de programar. Aprenderás a construir bibliotecas de prompts reutilizables, asistentes internos, análisis rápido de reportes y lineamientos de seguridad de datos para tu empresa.',
  'Inteligencia Artificial',
  'Básico',
  '6 horas · 3 módulos',
  4900,
  'USD',
  1,
  'Acceso inmediato al aula privada\nPlantillas de prompts listas para ventas, soporte y gerencia\nChecklist de privacidad y uso seguro de datos en IA\nActualizaciones del contenido sin costo adicional'
),
(
  2,
  'kommo-crm-desde-cero',
  'Kommo CRM: Ventas Predecibles desde Cero',
  'Diseña embudos efectivos, integra WhatsApp Business y evita perder prospectos por falta de seguimiento.',
  'Domina la metodología comercial que implementamos en empresas de alto volumen. Verás cómo estructurar etapas claras de pipeline, crear automatizaciones de seguimiento, configurar bots de calificación inicial y medir indicadores clave como tiempo de respuesta y tasa de cierre.',
  'CRM & Ventas',
  'Intermedio',
  '8 horas · 3 módulos',
  7900,
  'USD',
  1,
  'Acceso inmediato a todos los módulos y guías\nArquitectura de embudo comercial adaptable a tu rubro\nGuiones de calificación y seguimiento para WhatsApp\nTablero KPI de conversión y velocidad de respuesta'
),
(
  3,
  'automatizacion-n8n-whatsapp-api',
  'Automatización con n8n y WhatsApp API',
  'Conecta tu CRM, formularios web, correo y webhooks en flujos automáticos resilientes.',
  'Aprende a orquestar integraciones entre herramientas de negocio usando n8n. Desde webhooks seguros hasta respuestas inteligentes asistidas por IA, manejo de reintentos y monitoreo de errores en producción para eliminar el trabajo manual repetitivo.',
  'Automatización',
  'Avanzado',
  '10 horas · 3 módulos',
  9900,
  'USD',
  1,
  'Flujos de referencia documentados paso a paso\nBuenas prácticas de validación de webhooks y secretos\nIntegración de WhatsApp Business API con CRM\nEstrategias de reintento, alertas y control de fallos'
),
(
  4,
  'odoo-erp-esencial-pymes',
  'Odoo ERP Esencial para PyMEs',
  'Ordena inventario, facturación, compras y CRM en una sola plataforma escalable.',
  'Una hoja de ruta clara para gerentes y administradores que quieren pasar de hojas de cálculo dispersas a un ERP centralizado. Revisamos la configuración inicial, control de almacenes, ciclo de cotización a cobro y reportes financieros fundamentales.',
  'ERP & Operaciones',
  'Básico',
  '7 horas · 3 módulos',
  6900,
  'USD',
  1,
  'Guía de diagnóstico antes de migrar datos\nConfiguración de productos, variantes y listas de precio\nFlujo completo de compras, inventario y ventas\nPlantilla de control de calidad de datos maestros'
);

-- Módulos Curso 1: IA y ChatGPT Aplicado a Negocios
INSERT INTO curso_modulos (id, curso_id, orden, titulo, resumen) VALUES
(1, 1, 1, 'Fundamentos e Ingeniería de Prompts', 'Cómo piensa un modelo de lenguaje y cómo redactar instrucciones precisas para obtener respuestas útiles al primer intento.'),
(2, 1, 2, 'Productividad Comercial y Soporte', 'Casos reales para acelerar respuestas a clientes, propuestas comerciales, resúmenes de reuniones y documentación.'),
(3, 1, 3, 'Gobernanza, Seguridad y Adopción', 'Cómo implementar IA en tu equipo protegiendo información confidencial y midiendo el ahorro real de horas.');

-- Módulos Curso 2: Kommo CRM
INSERT INTO curso_modulos (id, curso_id, orden, titulo, resumen) VALUES
(4, 2, 1, 'Diseño de Embudo y Datos Clave', 'Definición de etapas, campos personalizados y reglas de asignación para eliminar fugas de leads.'),
(5, 2, 2, 'WhatsApp Business y Automatizaciones', 'Integración de canales de mensajería, plantillas, disparadores y seguimiento automático sin sonar robótico.'),
(6, 2, 3, 'Métricas Comerciales y Gestión', 'Cómo leer los reportes de Kommo, auditar conversaciones y entrenar al equipo para cerrar más.');

-- Módulos Curso 3: Automatización con n8n y WhatsApp API
INSERT INTO curso_modulos (id, curso_id, orden, titulo, resumen) VALUES
(7, 3, 1, 'Arquitectura de Flujos en n8n', 'Nodos esenciales, credenciales seguras, variables de entorno y transformación de JSON sin complicaciones.'),
(8, 3, 2, 'Webhooks, WhatsApp API e IA', 'Recepción verificada de eventos, clasificación de intención con LLM y sincronización en tiempo real con tu CRM.'),
(9, 3, 3, 'Resiliencia y Paso a Producción', 'Manejo de errores, idempotencia, límites de API y alertas automáticas cuando un flujo falla.');

-- Módulos Curso 4: Odoo ERP Esencial
INSERT INTO curso_modulos (id, curso_id, orden, titulo, resumen) VALUES
(10, 4, 1, 'Diagnóstico y Preparación de Datos', 'Qué limpiar y estandarizar antes de cargar clientes, proveedores y catálogo de productos.'),
(11, 4, 2, 'Operación de Ventas e Inventario', 'Desde la cotización hasta la entrega y reposición automática de almacén.'),
(12, 4, 3, 'Control Administrativo y Reportes', 'Seguimiento de cuentas por cobrar/pagar, tableros gerenciales y plan de adopción por roles.');

-- Lecciones Curso 1 (lección 1 incluye video y PDF protegidos en storage/media/demos/)
INSERT INTO curso_lecciones (modulo_id, orden, titulo, duracion, video_archivo, pdf_titulo, pdf_archivo, contenido) VALUES
(1, 1, 'Qué puede y qué no puede resolver la IA hoy', '15 min', 'demos/leccion-demo.mp4', 'Guía práctica: Fundamentos de IA', 'demos/guia-estudio-solveit.pdf', 'Antes de pagar licencias o prometer automatizaciones mágicas, conviene separar expectativas de capacidades reales.\n\nEn esta lección revisamos los tres tipos de tareas donde la IA genera retorno inmediato:\n- Síntesis y estructuración de información (actas, correos, cotizaciones).\n- Redacción adaptada al tono de la marca con revisión humana.\n- Clasificación y extracción de datos desde mensajes desordenados.\n\nEjercicio práctico: lista cinco tareas semanales repetitivas de tu equipo y marca cuáles no dependen de decisiones críticas ni contienen datos sensibles.'),
(1, 2, 'Estructura de prompt de 5 bloques (Contexto → Formato)', '22 min', NULL, NULL, NULL, 'Un prompt efectivo reduce las iteraciones innecesarias. Utiliza siempre la estructura:\n- Rol: define quién responde y su experiencia.\n- Contexto: rubro, público objetivo y restricciones.\n- Tarea: acción concreta en verbo imperativo.\n- Ejemplos: uno o dos casos reales de cómo se ve una buena salida.\n- Formato: tabla, lista con viñetas, JSON o correo listo para enviar.\n\nConsejo clave: pide al modelo que haga hasta 3 preguntas aclaratorias antes de redactar cuando el encargo sea ambiguo.'),
(1, 3, 'Iteración guiada y verificación contra alucinaciones', '18 min', NULL, NULL, NULL, 'Nunca copies cifras, cláusulas legales o precios directamente desde una respuesta sin validarlos.\n\nAplica este protocolo de control:\n- Exige citas o fragmentos exactos del texto fuente que tú mismo pegaste.\n- Solicita una tabla de supuestos y datos faltantes.\n- Ejecuta una segunda pasada pidiendo críticas desde el punto de vista de un cliente escéptico.'),
(2, 1, 'Biblioteca de prompts para ventas y cotizaciones', '25 min', NULL, NULL, NULL, 'Construye un documento compartido con plantillas estandarizadas para cada etapa comercial:\n- Primer contacto tras una consulta por WhatsApp o formulario.\n- Resumen de llamada de descubrimiento con próximos pasos.\n- Seguimiento respetuoso a cotizaciones enviadas hace 48 horas.\n- Respuesta estructurada a objeciones frecuentes de precio o tiempo.\n\nEl secreto está en mantener un espacio para variables entre corchetes como [empresa], [dolor_principal] y [plazo].'),
(2, 2, 'Atención al cliente asistida sin perder cercanía', '20 min', NULL, NULL, NULL, 'La IA debe reducir el tiempo de respuesta del equipo, no reemplazar el criterio humano en reclamos delicados.\n\nConfigura tres reglas claras:\n- Preguntas frecuentes operativas (horarios, requisitos, ubicación): borrador rápido listo para confirmar.\n- Casos de soporte técnico: guía de diagnóstico paso a paso antes de escalar.\n- Quejas o incidencias: escalamiento directo a un responsable humano con resumen del historial.'),
(2, 3, 'Resúmenes ejecutivos y minutas automáticas', '16 min', NULL, NULL, NULL, 'Transforma notas desordenadas de una reunión de 45 minutos en un plan accionable en menos de dos minutos.\n\nPide siempre extraer cuatro bloques:\n- Decisiones acordadas con fecha.\n- Tareas asignadas con responsable único.\n- Riesgos o bloqueos pendientes.\n- Próxima fecha de revisión.'),
(3, 1, 'Política interna de privacidad y datos prohibidos', '19 min', NULL, NULL, NULL, 'Antes de escalar el uso en toda la empresa, publica una política simple de una página:\n- Nunca ingresar contraseñas, tokens, claves API ni datos de tarjetas.\n- Anonimizar cédulas, direcciones y nombres de clientes cuando no sean indispensables.\n- Usar cuentas corporativas con controles de retención desactivados para entrenamiento.'),
(3, 2, 'Plan de adopción de 30 días por departamento', '20 min', NULL, NULL, NULL, 'La herramienta por sí sola no cambia hábitos. Implementa una ruta por semanas:\n- Semana 1: un caso piloto en un solo equipo.\n- Semana 2: documentación de 5 prompts ganadores.\n- Semana 3: sesión práctica de 60 minutos con casos reales.\n- Semana 4: medición de minutos ahorrados y ajustes.');

-- Lecciones Curso 2
INSERT INTO curso_lecciones (modulo_id, orden, titulo, duracion, video_archivo, pdf_titulo, pdf_archivo, contenido) VALUES
(4, 1, 'Por qué se pierden ventas en WhatsApp sin un CRM', '14 min', 'demos/leccion-demo.mp4', 'Guía práctica: Arquitectura Kommo CRM', 'demos/guia-estudio-solveit.pdf', 'Cuando todo vive en teléfonos personales, las conversaciones se entierran, nadie sabe qué prospecto está listo para comprar y el negocio depende de la memoria de cada asesor.\n\nUn CRM conversacional centraliza el historial, asigna responsables y garantiza visibilidad gerencial en tiempo real.'),
(4, 2, 'Diseño de etapas de pipeline orientadas a acciones', '26 min', NULL, NULL, NULL, 'Cada etapa del embudo debe representar un compromiso verificable del cliente, no una sensación.\n\nEjemplo recomendado:\n- Nuevo lead (sin contacto todavía).\n- Calificado (confirmó necesidad y presupuesto estimado).\n- Diagnóstico agendado (fecha y hora confirmadas).\n- Propuesta enviada (cotización compartida con fecha de seguimiento).\n- Negociación / Cierre.\n- Ganado o Perdido con motivo obligatorio.'),
(4, 3, 'Campos personalizados que sí aportan valor', '18 min', NULL, NULL, NULL, 'Evita formularios interminables que nadie llena. Limítate a los datos que disparan decisiones:\n- Origen del lead (Instagram, Web, Referido).\n- Servicio de interés.\n- Urgencia o fecha estimada.\n- Motivo de pérdida (obligatorio al cerrar en perdido).'),
(5, 1, 'Buenas prácticas de WhatsApp Business API', '22 min', NULL, NULL, NULL, 'Comprende la diferencia entre conversaciones iniciadas por el cliente y plantillas aprobadas luego de la ventana de 24 horas.\n\nRecomendaciones clave:\n- Obtén consentimiento explícito antes de enviar seguimientos proactivos.\n- Mantén mensajes cortos, claros y con una sola pregunta por turno.\n- Incluye siempre la opción de hablar con un asesor humano.'),
(5, 2, 'Automatizaciones de seguimiento y tareas', '24 min', NULL, NULL, NULL, 'Configura recordatorios automáticos para que ningún prospecto quede sin respuesta:\n- Tarea inmediata si un lead lleva más de 15 minutos sin atención.\n- Mensaje amable a las 24 horas si no respondió la propuesta.\n- Movimiento automático a seguimiento futuro si el cliente pide esperar 30 días.'),
(5, 3, 'Salesbot para calificación inicial ordenada', '25 min', NULL, NULL, NULL, 'Usa flujos breves para capturar tres datos clave (nombre, empresa y necesidad principal) antes de asignar el chat al ejecutivo correcto. Así ahorras tiempo sin frustrar al usuario con menús largos.'),
(6, 1, 'Tablero semanal de KPIs comerciales', '21 min', NULL, NULL, NULL, 'Revisa cada lunes estos cuatro números:\n- Tiempo mediano de primera respuesta.\n- Volumen de leads por canal.\n- Tasa de paso entre propuesta enviada y cierre.\n- Principales motivos de pérdida en los últimos 30 días.'),
(6, 2, 'Rutina de auditoría de conversaciones', '17 min', NULL, NULL, NULL, 'Selecciona 5 conversaciones ganadas y 5 perdidas al azar cada semana para identificar patrones de lenguaje, objeciones recurrentes y oportunidades de capacitación del equipo.');

-- Lecciones Curso 3
INSERT INTO curso_lecciones (modulo_id, orden, titulo, duracion, video_archivo, pdf_titulo, pdf_archivo, contenido) VALUES
(7, 1, 'Mapa mental: disparadores, transformación y acciones', '18 min', 'demos/leccion-demo.mp4', 'Guía práctica: Flujos en n8n', 'demos/guia-estudio-solveit.pdf', 'Todo flujo confiable en n8n se compone de tres fases claras:\n- Trigger: recibe un evento (webhook, horario o cambio en base de datos).\n- Procesamiento: valida campos obligatorios, limpia texto y transforma la estructura.\n- Destino: ejecuta la acción idempotente y devuelve respuesta clara.'),
(7, 2, 'Manejo seguro de credenciales y variables', '22 min', NULL, NULL, NULL, 'Jamás pegues tokens o llaves API directamente dentro de un nodo HTTP o en el código.\n\nSepara entornos de prueba y producción, almacena secretos en el gestor de credenciales de n8n y aplica principio de mínimo privilegio en cada token.'),
(8, 1, 'Recepción y validación de webhooks entrantes', '28 min', NULL, NULL, NULL, 'Todo endpoint público puede recibir llamadas malformadas o duplicadas.\n\nImplementa siempre:\n- Verificación de firma o secreto compartido antes de procesar.\n- Validación estricta del esquema JSON esperado.\n- Respuesta HTTP 200 rápida y procesamiento desacoplado cuando la tarea tarda varios segundos.'),
(8, 2, 'Integración de WhatsApp API con clasificación IA', '30 min', NULL, NULL, NULL, 'Conecta los mensajes entrantes a un clasificador estructurado (JSON estricto) que identifique intención, urgencia y datos extraídos antes de decidir si responde automáticamente o escala a un asesor en el CRM.'),
(9, 1, 'Idempotencia y prevención de duplicados', '24 min', NULL, NULL, NULL, 'Las plataformas reintentan webhooks cuando hay latencia. Registra el identificador único del evento antes de ejecutar acciones con efectos secundarios (crear facturas, enviar correos o asignar citas).'),
(9, 2, 'Alertas de error y monitoreo en producción', '20 min', NULL, NULL, NULL, 'Configura un Error Workflow dedicado que notifique de inmediato con contexto mínimo (nombre del flujo, nodo fallido y marca de tiempo) sin incluir jamás contraseñas ni datos sensibles del cliente.');

-- Lecciones Curso 4
INSERT INTO curso_lecciones (modulo_id, orden, titulo, duracion, video_archivo, pdf_titulo, pdf_archivo, contenido) VALUES
(10, 1, 'Qué limpiar antes de importar tu catálogo', '16 min', 'demos/leccion-demo.mp4', 'Guía práctica: Datos maestros Odoo', 'demos/guia-estudio-solveit.pdf', 'El error más común al implementar un ERP es migrar datos sucios.\n\nAntes de la primera carga:\n- Unifica códigos SKU y elimina duplicados.\n- Define unidades de medida consistentes.\n- Separa productos almacenables de servicios y consumibles.'),
(10, 2, 'Estructura de usuarios, roles y permisos mínimos', '20 min', NULL, NULL, NULL, 'Asigna accesos según responsabilidad real (Ventas, Compras, Almacén, Contabilidad) para proteger la trazabilidad y reducir errores accidentales.'),
(11, 1, 'Del presupuesto a la orden de venta y despacho', '25 min', NULL, NULL, NULL, 'Recorre el ciclo completo en Odoo: cotización aprobada, generación automática de orden de entrega, verificación de stock disponible y facturación vinculada.'),
(11, 2, 'Reglas de reordenamiento y control de almacén', '24 min', NULL, NULL, NULL, 'Configura stock mínimo y máximo para evitar quiebres en tus productos de mayor rotación sin inmovilizar capital innecesario.'),
(12, 1, 'Cuentas por cobrar, pagos y conciliación', '23 min', NULL, NULL, NULL, 'Estandariza el registro diario de cobranzas para conocer en cualquier momento el flujo de caja real, vencimientos pendientes y margen por línea de producto.'),
(12, 2, 'Checklist de salida a producción sin fricciones', '18 min', NULL, NULL, NULL, 'Valida con un lote de transacciones piloto, ejecuta inventario inicial contado y agenda sesiones cortas de acompañamiento durante las primeras dos semanas.');
