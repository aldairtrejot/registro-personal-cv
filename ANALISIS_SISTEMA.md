# Análisis de Registro-Personal-CV previo a actualizaciones

Evaluación del 2 de diciembre de 2026, zona America/Mexico_City. Código de referencia: commit `3dad80e` y árbol de trabajo inicialmente limpio.

El sistema dispone de captura curricular, revisión, folios, importación de empleados y exportaciones funcionales, pero presenta dos riesgos críticos: el acceso al expediente del empleado sin acreditar su identidad y la posible selección de un PDF de otro expediente. También se comprobaron pérdida de información durante el reemplazo de experiencias, diferencias entre el esquema real y las migraciones, datos capturados que no se conservan y generación de documentos con contenido incorrectamente interpretado.

**Dictamen:** conviene resolver los hallazgos críticos y establecer una línea base reproducible de base de datos y pruebas antes de incorporar cambios que afecten captura, revisión o documentos. Que las pruebas actuales pasen no acredita la seguridad del flujo completo.

## Alcance y evidencia

Se revisaron rutas, controladores, servicios, modelos, middleware, migraciones, seeders, configuración, componentes Vue principales, vistas y pruebas. Las comprobaciones sobre PostgreSQL se limitaron a metadatos y resultados agregados dentro de transacciones declaradas de solo lectura. Los escenarios que modifican datos se ejecutaron contra SQLite en memoria con registros sintéticos. La conversión de documentos utilizó datos sintéticos y directorios temporales.

La base examinada es la configurada en este entorno local; sus cifras y configuración no se atribuyen a producción. No se cambiaron código funcional, dependencias, configuración ni registros existentes. Este informe es el único archivo añadido al repositorio.

| Comprobación | Resultado y alcance |
| --- | --- |
| Sintaxis PHP | 79 archivos propios revisados, sin errores de sintaxis. |
| Registro de rutas | `php artisan route:list --except-vendor -v` carga 40 rutas. Los endpoints del wizard tienen middleware `web`; las operaciones de revisión añaden `auth` y `role:1,3`. |
| Suite existente | `php vendor/phpunit/phpunit/phpunit --do-not-cache-result`: 15 pruebas, 49 aserciones, todas satisfactorias. |
| Composer | `composer validate --no-check-publish`: manifiesto válido. |
| Compilación | Vite compila 145 módulos en un directorio temporal, sin reemplazar `public/build`. Advierte un bloque JS de 518,74 kB, 160,56 kB comprimido. |
| PDF sintético | Conversión DOCX a PDF satisfactoria: 102.982 bytes y cabecera `%PDF-`. No incluye una validación visual de todas las páginas. |
| Dependencias PHP | `composer audit --locked --format=json`: 44 avisos distribuidos en 10 paquetes. |
| Dependencias JavaScript | `npm audit --json`: 18 entradas de paquetes afectados, 16 altas, una crítica y una baja. No son 18 avisos independientes ni 18 fallos demostrados de la aplicación. |
| Operación externa | No se enviaron correos reales ni se ejecutaron pruebas de carga, restauraciones o despliegues. |

Las reproducciones se hicieron invocando controladores y métodos con datos sintéticos; su exposición HTTP se contrastó con el registro de rutas. No sustituyen una prueba completa de navegador, sesiones y CSRF. No se midió cobertura de líneas.

## Arquitectura y módulos existentes

La aplicación es un monolito Laravel con componentes Vue montados en páginas Blade. PostgreSQL utiliza principalmente el esquema `profesionalizacion`; algunas consultas dependen además del `search_path`. Las rutas con prefijo `/api` están declaradas en archivos web y conservan el manejo de sesión y CSRF del grupo `web`.

| Módulo | Funciones y proceso actual | Dependencias relevantes |
| --- | --- | --- |
| Acceso de revisores | Login por correo, contraseña y usuario activo; limitación de intentos; cierre e invalidación de sesión. | `usuarios_sistema`, caché, sesiones. |
| Autorización | Consulta de asignaciones activas de roles; acceso de roles 1 y 3 al módulo revisor. | `rel_usuario_rol`, middleware `CheckRole`, directiva Blade `hasrole`. |
| Identificación del empleado | Consulta por CURP y captura o reemplazo del correo. Los endpoints denominados token no acreditan su posesión. | `tbl_empleados`, catálogo de puestos por el atributo calculado `puesto_label`. |
| Datos personales | Nombres, correo, nacionalidad solicitada, puesto, fecha de inicio y adscripción; cambia el estado a edición. | Empleado y catálogos organizacionales. |
| Experiencia | Reemplazo de hasta tres experiencias y orden de captura. | `tbl_cv_experiencia_laboral`, empleado. |
| Estudios | Un registro esperado por empleado; institución, país, nivel, cédula y textos de carrera y área. | Catálogos académicos y `rel_carreras`. |
| Cursos y envío | Cursos opcionales, hasta cinco; al enviar cambia el estado a enviado. | `tbl_cv_cursos_capacitaciones`, empleado. |
| Revisión | Listado, búsqueda, filtros, detalle, cambio de puesto, aprobación y rechazo con motivo. | Todos los datos curriculares, roles, folios y correo. |
| Folios | Asignación automática al aprobar y sustitución manual; tabla de asignaciones y contador. | `cv_folios`, `cv_folio_sequences`, empleado, bloqueos y transacciones. |
| Carga masiva | Excel, detección de encabezados, validación y duplicados, vista previa, confirmación y reporte. | PhpSpreadsheet, JSON privados en disco, empleados y bitácora de cargas. |
| Excel | Reporte por estado y exportación de aprobados por trimestre o rango. | Empleados, estudios, experiencias, puestos, unidades y folios. |
| PDF y ZIP | Plantilla DOCX, sustitución de campos, LibreOffice y archivos temporales; ZIP de aprobados por actualización. | PhpWord, Symfony Process, LibreOffice, ZIP, sistema de archivos y plantilla. |

### Dependencias que propagan cambios

| Cambio propuesto | Componentes que deben verificarse juntos |
| --- | --- |
| Autenticación del empleado | Acceso inicial, todos los guardados, recuperación del expediente, correcciones por rechazo y límites de intentos. |
| Campos de empleado | Validación, longitudes en PostgreSQL, serialización, carga masiva, vista de detalle, correo, Excel y plantilla DOCX. |
| Puestos o adscripciones | Catálogos, llaves foráneas, combos, IDs persistidos, `puesto_label`, búsqueda y ambos reportes. |
| Estados del CV | Edición permitida, envío, aprobación, rechazo, asignación de folio, filtros y exportación de aprobados. |
| Folios | Secuencia, asignación manual, restricciones únicas, nombres de PDF y referencias entre hojas de Excel. |
| Estudios o experiencia | Reanudación del wizard, reemplazo seguro, orden del detalle y Excel, selección del PDF y completitud al enviar. |
| Fechas o periodos | Zona horaria, marcas de actualización, límites de consulta, trimestre declarado y nombres de documentos. |
| Plantilla o conversor | Variables DOCX, escape XML, tipografía y paginación, proceso externo, aislamiento de temporales, PDF individual y ZIP. |
| Almacenamiento o escalamiento | Sesiones, caché, previews JSON, idempotencia de importación, archivos temporales y descarga desde otra instancia. |

## Estado de la base examinada

Hay 596 empleados: 582 sin captura, dos en edición, nueve aprobados y tres rechazados. No hay enviados en esta instantánea. Los nueve aprobados tienen folio, estudios y al menos una experiencia; las asignaciones existentes coinciden entre `tbl_empleados` y `cv_folios`. No se detectaron empleados con múltiples filas de estudios. Estos resultados describen los datos actuales, no restricciones garantizadas para próximas escrituras.

Se encontraron tres grupos de correos repetidos al normalizar espacios y mayúsculas. `cat_unidades` contiene diez filas y `cat_unidades_adscripcion` ninguna. La llave foránea real del empleado apunta a `cat_unidades`, mientras que la migración inicial declara `cat_unidades_adscripcion`.

La tabla `profesionalizacion.migrations` registra únicamente `2026_10_13_000001_create_tbl_empleados_cargas_masivas`. Las tablas históricas existen, pero ese historial no acredita su construcción con las migraciones del repositorio. No se ejecutaron migraciones para intentar corregirlo durante el análisis.

## Hallazgos críticos

### C01 Acceso y modificación del expediente sin acreditar identidad

**Evidencia:** `routes/app/revisor/cv/web.php:28`, `app/Http/Controllers/Cv/WizardController.php:63`, `:130`, `:165`, `:226`, `:262` y `:315`.

Los endpoints del empleado no requieren autenticación ni una autorización vinculada al expediente. `sendToken` y `validateToken` aceptan CURP y correo, reemplazan el correo existente y devuelven el modelo de empleado. El segundo método no valida token alguno. Los guardados posteriores buscan nuevamente al empleado por la CURP enviada por el cliente.

La prueba aislada devolvió HTTP 200, el expediente y el correo reemplazado. CSRF y CORS no demuestran identidad del titular: una persona que acceda al propio sitio puede obtener la sesión de navegador necesaria para cursar solicitudes.

**Impacto:** divulgación de campos del empleado y alteración de datos personales o curriculares de otra persona que tenga una CURP conocida. La devolución del modelo completo amplía los campos expuestos si se añaden nuevas columnas.

**Corrección previa a actualizaciones:** definir un mecanismo de acreditación de identidad y una sesión o autorización que identifique al empleado. Resolver el expediente desde esa identidad en cada operación, verificar el canal antes de reemplazar el correo, limitar intentos y responder únicamente con campos expresamente autorizados. Enviar un código al correo arbitrario recién capturado no acredita por sí solo que pertenezca al titular.

### C02 La recuperación del PDF puede devolver un expediente diferente

**Evidencia:** `app/Services/Cv/CvFichaPdfService.php:416` y `:438`.

Si no aparece el archivo esperado ni uno con su prefijo, `findGeneratedPdf` busca cualquier PDF del directorio compartido con una modificación reciente y devuelve el más nuevo. Luego puede renombrarlo con el nombre esperado.

**Reproducción:** en un directorio sintético con un único PDF ajeno al nombre buscado, el método seleccionó ese archivo. No se necesitó ejecutar dos solicitudes concurrentes para demostrar la selección incorrecta.

**Impacto:** mezcla de documentos entre empleados y posible incorporación del archivo incorrecto a un ZIP, especialmente cuando una conversión falla y hay actividad simultánea.

**Corrección:** generar y buscar únicamente dentro de un directorio exclusivo por ejecución, exigir coincidencia exacta y fallar si falta el PDF. La limpieza y el renombrado tampoco deben actuar sobre archivos de otra ejecución.

## Hallazgos de prioridad alta

### A01 Reemplazo de experiencias y cursos sin atomicidad

**Evidencia:** `app/Http/Controllers/Cv/WizardController.php:244`, `:246` y `:357`.

El guardado elimina las filas existentes y crea las nuevas sin una transacción. Una falla intermedia deja al expediente sin la versión anterior y con una versión parcial. Dos solicitudes simultáneas también pueden interferirse.

Se reprodujeron dos escenarios en memoria. Con `experiencias: [[]]`, la validación terminó sin la clave esperada en los datos validados; el controlador borró las experiencias y después lanzó `Undefined array key "experiencias"`. Al provocar una falla sintética en la segunda inserción quedó solamente la primera fila nueva. Además, una experiencia con `puesto: null` fue aceptada como registro vacío con HTTP 200.

**Corrección:** validar una estructura interna suficiente antes de borrar, definir si la experiencia puede omitirse y realizar el reemplazo completo dentro de una transacción con control de concurrencia por expediente. Aplicar la misma garantía a cursos y al cambio de estado final.

### A02 Estados y envío sin reglas de transición ni validación integral

**Evidencia:** `WizardController.php:220`, `:370`; `RevisorController.php:147`.

Guardar datos personales fuerza el estado 1 aunque el expediente esté aprobado. Guardar cursos con `enviar=true` cambia al estado 2 sin comprobar las demás secciones. Las experiencias y los estudios pueden cambiar sin revisar el estado; una modificación directa puede conservar el estado aprobado. El revisor acepta cualquiera de los cuatro estados permitidos sin validar el estado de origen o la completitud.

**Reproducción:** un aprobado pasó a edición al guardar datos personales. Por separado, un empleado en estado 0 pasó a enviado invocando únicamente el guardado de cursos.

**Corrección:** establecer transiciones permitidas, permisos por transición y validación integral al enviar y aprobar. Los cambios sobre un CV aprobado deben conservar una versión aprobada o activar explícitamente una nueva revisión. Registrar actor, fecha y motivo.

### A03 Las migraciones no reconstruyen el sistema actual

**Evidencia:** `database/migrations`, `CatalogosController.php`, `CvFolioService.php`, `UsuarioSistema.php` y metadatos PostgreSQL.

Faltan migraciones para usuarios, roles y su relación; tablas de folios y secuencias; varios catálogos organizacionales y académicos y sus relaciones; y `motivo_rechazo_cv`. Tampoco se crea explícitamente el esquema PostgreSQL requerido. La migración de catálogos contiene un diseño de carreras anterior al utilizado por los endpoints actuales.

La diferencia de la llave foránea de adscripción y el historial de una sola migración confirman que instalación y base existente no están alineadas. Un `migrate` sobre esta base puede intentar crear tablas que ya existen; una instalación vacía no obtiene todas las dependencias del sistema.

**Corrección:** inventariar y versionar el esquema real con sus restricciones, datos iniciales necesarios y una estrategia de línea base para instalaciones existentes. Probar instalación vacía y actualización sobre una copia restaurada. Evitar `migrate:fresh`, rollback o inserción indiscriminada de historial sobre la base operativa.

### A04 Datos solicitados al usuario que no se conservan

**Evidencia:** `RegistroWizard.vue:1717`; `WizardController.php:165` y `:214`; metadatos de `tbl_empleados`.

La interfaz envía `id_puesto_especifico` e `id_coordinacion`; el controlador no los valida ni los persiste. La nacionalidad es obligatoria, pero se guarda solamente si existe la columna, que no está presente en la base examinada. El usuario recibe éxito pese a que ese dato se descarta.

Adicionalmente, `Empleado::getPuestoLabelAttribute` prioriza el puesto genérico de catálogo frente al texto `puesto_actual`, donde el wizard coloca el puesto específico. Detalle, Excel y PDF pueden mostrar un puesto diferente del seleccionado.

**Corrección:** decidir el modelo canónico de puesto, coordinación y nacionalidad; agregar columnas y relaciones mediante migraciones compatibles; guardar sus identificadores y definir una regla de presentación común.

### A05 Reingreso sin recuperar el expediente curricular

**Evidencia:** `resources/js/app/registro/RegistroWizard.vue:1173` y `:1644`.

Al validar la CURP se rellenan algunos datos personales, pero no experiencias, estudios ni cursos. Tampoco se recuperan nacionalidad, coordinación y puesto específico ni se presenta el motivo del rechazo. Esas secciones comienzan con sus valores iniciales. Al avanzar de nuevo, el reemplazo puede borrar información previa aunque el usuario solo pretendiera corregir un dato.

**Corrección:** después de autorizar al titular, recuperar todas las secciones, restaurar combos en cascada y mostrar estado y motivo de corrección. Diferenciar explícitamente una actualización de una sección sin cambios y su eliminación voluntaria.

### A06 Longitudes y referencias aceptadas incompatibles con PostgreSQL

**Evidencia:** `WizardController.php:179`, `:181`, `:268`; migración de empleados; `EmpleadoCargaMasivaService.php:265`.

`area_adscripcion` acepta 250 caracteres y la columna real tiene 150. Los catálogos permiten nombres mayores que los límites de algunos textos de destino. La carga masiva valida caracteres de los nombres, pero no su longitud máxima de 150. Una fila aprobada en preview puede fallar al confirmar y revertir todo el lote.

En el wizard los IDs de país, nivel, puesto y unidad se validan como enteros, sin comprobar existencia y actividad. El servidor acepta además etiquetas de país, nivel y carreras suministradas por el cliente sin verificar su correspondencia con los catálogos o la combinación de carrera y área. Las llaves foráneas existentes evitan ciertas referencias inválidas, pero pueden convertirlas en errores de base de datos en vez de respuestas 422; no evitan etiquetas falsas.

**Corrección:** alinear límites, validar referencias y sus relaciones, y derivar las etiquetas desde datos confiables del servidor. Adoptar una política explícita para catálogos inactivos e históricos.

### A07 Interpretación de fórmulas en el reporte por estatus

**Evidencia:** `ReporteCvController.php:159` y `:585`; `EmpleadoCargaMasivaController.php:144`.

El reporte por estatus utiliza `textoReporte`, que no neutraliza fórmulas, y escribe mediante `setCellValue`. La exportación de aprobados sí tiene otra función, `excelText`, que contempla ese caso. En una prueba con `=1+1`, la celda del reporte por estatus quedó como tipo `f`, fórmula. El reporte de carga también escribe textos con el enlace automático de tipos, por lo que debe revisarse el nombre original del archivo y otros textos libres.

**Impacto:** contenido controlado por datos del expediente puede interpretarse como fórmula al abrir el archivo. El comportamiento posterior depende de la aplicación de hojas de cálculo y su configuración.

**Corrección:** escribir texto libre como tipo cadena explícito de forma uniforme en todas las exportaciones. Conservar tipos numéricos y de fecha únicamente en columnas destinadas a ello.

### A08 Los caracteres especiales pueden romper el DOCX

**Evidencia:** `CvFichaPdfService.php:174`, `:177` y `:645`; configuración instalada de PhpWord.

`safeDocx` elimina caracteres de control, pero no escapa XML. PhpWord tiene desactivado por defecto el escape de salida en esta instalación. Al reemplazar el nombre con `AUDITORIA & PRUEBA <SINTETICA>`, el `word/document.xml` resultante no fue XML válido.

La comprobación actual verifica que el ZIP del DOCX contenga los archivos esperados; no verifica su XML. Una institución que contenga `&` también puede disparar este problema sin intención de alterar el documento.

**Corrección:** activar el escape correcto de PhpWord, verificar el XML generado y probar acentos, ampersand, comillas, signos angulares y texto extenso. Combinar con C02 para que una conversión fallida no termine devolviendo otro PDF.

### A09 Avisos de seguridad pendientes en dependencias

Las versiones instaladas incluyen Laravel 12.63.0, PhpSpreadsheet 5.8.0, PhpWord 1.4.0, Symfony Process 7.4.13, Vue 3.5.25, Axios 1.18.1 y Vite 6.4.3. Los archivos de bloqueo fijan esas versiones; los rangos de `composer.json` y `package.json` no aseguran que una instalación reciba correcciones.

| Ecosistema | Resultado del análisis al 2 de diciembre de 2026 |
| --- | --- |
| Composer | 44 avisos en Guzzle, Laravel, CommonMark, Flysystem, PhpSpreadsheet y componentes HttpFoundation, HttpKernel, Mailer, Mime y Routing de Symfony. |
| npm | 18 entradas afectadas, incluidas dependencias transitivas. La entrada crítica corresponde a `shell-quote`, utilizada en herramientas de desarrollo. Hay entradas altas de Axios, Vue y herramientas de compilación. |

El aviso crítico de Laravel revisado corresponde a `TokenGuard`. Esta aplicación configura autenticación mediante sesión y no se encontró un guard de ese tipo, por lo que el aviso no demuestra un bypass explotable en el login actual. [Aviso del mantenedor de Laravel](https://github.com/laravel/framework/security/advisories/GHSA-f9x3-7vq9-cph6).

También se revisaron avisos de lectores de hojas de cálculo y de proxies confiables. Su aplicabilidad depende del lector alcanzable o de la configuración, respectivamente. La presencia del paquete afectado exige revisión, sin atribuir automáticamente todos sus escenarios a esta aplicación. [Aviso del mantenedor de PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet/security/advisories/GHSA-j2w7-387v-m2rq), [aviso del mantenedor de Symfony](https://github.com/symfony/symfony/security/advisories/GHSA-xg2q-4rrq-657q).

**Corrección:** actualizar de forma dirigida con revisión de compatibilidad y volver a ejecutar auditorías, pruebas de autenticación, importación y documentos. No ejecutar una corrección forzada global como sustituto del análisis. Axios está declarado en `devDependencies`, pero se importa en el código distribuido al navegador: omitir dependencias de desarrollo en una auditoría no basta para evaluar ese contenido.

### A10 El seeder puede restablecer una contraseña privilegiada conocida

**Evidencia:** `database/seeders/AdminSoporteRhSeeder.php:13` y `:19`; `DatabaseSeeder.php`.

El seeder utiliza `updateOrCreate` para la cuenta de soporte y escribe una contraseña fija, además de activar la cuenta y su rol 1. Repetir `db:seed` sobre una instalación existente puede reemplazar su contraseña y reactivar privilegios. Este análisis no utilizó esa contraseña ni comprobó si coincide con la cuenta actual.

**Corrección:** separar la creación inicial de cuentas de los datos de referencia, eliminar la contraseña fija y evitar restablecimientos y reactivaciones implícitos. Incorporar una operación explícita y trazable para aprovisionar administradores.

## Hallazgos de prioridad media

### M01 Fechas y periodos con reglas distintas

**Evidencia:** `WizardController.php:232` y `:322`; `RegistroWizard.vue:1831`; métodos de periodo en `ReporteCvController` y `RevisorPdfController`.

La experiencia permite fechas futuras o fin anterior a inicio. Los cursos validan fechas en Vue, pero el servidor recibe un `periodo` libre y descarta los campos estructurados de fecha. La importación y el wizard usan expresiones distintas para CURP; ninguna constituye verificación oficial de identidad y la validación de importación tampoco garantiza todas las fechas de calendario o el dígito verificador.

Los rangos de reportes usan `Carbon::createFromFormat` sin exigir una coincidencia estricta de ida y vuelta. Deben probarse fechas imposibles que Carbon puede normalizar. Establecer las reglas comunes en el servidor y conservar fechas estructuradas para cursos.

### M02 Unicidad de correo declarada pero eludible

**Evidencia:** `WizardController.php:379` y `:403`, frente a los guardados efectivos y la estructura real.

Existe una comprobación de disponibilidad, pero `sendToken`, `validateToken` y `saveDatosPersonales` no la invocan. El wizard tampoco la utiliza. No hay restricción única equivalente en la base; ya existen tres grupos repetidos.

Definir primero si un correo puede ser compartido por varios empleados. Si debe ser único, conciliar los casos existentes y aplicar una restricción normalizada en base de datos junto con validación en todos los caminos de escritura.

### M03 Relación de roles rota y mecanismos de autorización duplicados

**Evidencia:** `UsuarioSistema.php:36`, `CheckRole.php`, `RolMiddleware.php`, `LoadUserRoles.php` y `AppServiceProvider.php`.

`UsuarioSistema::roles()` referencia `Rol::class`, pero ese modelo no existe; el disponible es `CatRol`. La invocación aislada produjo `Class "App\Models\Cv\Rol" not found`. El middleware activo consulta la relación directamente y por ello puede seguir funcionando.

`LoadUserRoles` está desactivado y `RolMiddleware` admite continuar cuando el usuario no implementa `hasRol`. Este último no es el alias activo; su comportamiento se volvería relevante si una actualización lo utiliza. Unificar el mecanismo antes de reutilizar esos componentes y probar usuarios sin rol, con rol inactivo y con cada rol autorizado.

### M04 Captcha presentado sin validación en el servidor

**Evidencia:** `resources/js/app/auth/login.vue:87` y `AuthLoginController.php:17`.

El formulario solicita captcha, pero el login solo valida correo y contraseña. Se puede omitir el captcha sin que esa condición rechace la solicitud. El límite de cinco intentos por correo e IP durante un minuto sí está implementado.

Decidir si se mantiene captcha y hacerlo verificable en el servidor. Revisar límites complementarios por IP y cuenta según el acceso esperado; normalizar de forma consistente el correo antes de consultarlo y limitar tipos y longitudes de las credenciales.

### M05 Sesiones activas después de desactivar al usuario

**Evidencia:** `AuthLoginController.php:32`, `UsuarioSistema.php` y `CheckRole.php`.

El indicador `activo` del usuario se verifica al iniciar sesión. El middleware de rol comprueba la asignación activa del rol, pero no vuelve a comprobar el indicador del usuario. Desactivar únicamente la cuenta puede dejar una sesión ya abierta con acceso mientras mantenga sus roles activos.

Comprobar el estado del usuario durante la autorización e invalidar las sesiones correspondientes al desactivarlo. Probar por separado desactivación de cuenta y de asignación de rol.

### M06 Correo de rechazo con destinatario histórico y recuperación incompleta

**Evidencia:** `RevisorController.php:239`, `:241` y `:283`.

La notificación prioriza el correo del último token histórico sobre el correo actual del empleado, aunque el registro actual ya no usa tokens. Puede enviarse al destinatario anterior. La consulta de tokens está fuera del bloque que captura las fallas de envío: si esa consulta falla, el rechazo ya confirmado puede terminar con respuesta de error.

El envío se realiza de forma síncrona después del commit y no queda una tarea durable para reintentarlo. Usar un correo verificado canónico, capturar por separado fallas de resolución y transporte, y registrar una notificación pendiente con reintentos. La operación debe comunicar claramente que el rechazo fue guardado aunque el correo siga pendiente.

### M07 Confirmación masiva sin idempotencia durable

**Evidencia:** `EmpleadoCargaMasivaService.php:51`, `:59`, `:125` y `:461`; migración de bitácora.

El indicador de confirmación reside en un JSON, sin bloqueo de lectura y actualización ni una clave única por token en la bitácora. El archivo se escribe antes del commit de base de datos. Si el commit falla después de escribir el JSON, puede quedar marcado como confirmado sin la transacción; si la escritura falla sin lanzar excepción, ocurre la inconsistencia inversa. Dos confirmaciones pueden consultar simultáneamente el mismo preview.

No se reprodujo una carrera entre procesos: es un riesgo deducido del orden de operaciones y de las restricciones existentes. La restricción única de CURP ayuda a impedir empleados duplicados, pero no garantiza una confirmación consistente.

Guardar el estado de la importación en base de datos con token único, bloqueo y resultado estable por reintento. Utilizar escritura atómica y comprobar resultados para cualquier archivo auxiliar.

### M08 Vistas previas sin caducidad ni comprobación de propietario

**Evidencia:** `EmpleadoCargaMasivaService.php:136` y `:461`; `EmpleadoCargaMasivaController.php:73`.

Los JSON contienen información personal, no tienen expiración ni tarea de limpieza. Confirmación y reporte no verifican que el usuario sea el creador del preview; basta tener un rol revisor y conocer el token. El token UUID reduce la posibilidad de adivinarlo, pero no reemplaza una política de acceso.

Definir si los revisores comparten cargas, aplicar esa política de forma explícita, establecer caducidad y retención y registrar creador y confirmador por separado. El almacenamiento local también debe resolverse si habrá más de una instancia.

### M09 Importación y exportación sin límites operativos suficientes

**Evidencia:** `EmpleadoCargaMasivaService.php:152`, `:168`, `:322` y `:421`; `RevisorPdfController.php:48`; `ReporteCvController.php:197`.

La importación limita el archivo a 15 MB, pero carga el libro completo, sin un máximo de filas o celdas. El tamaño comprimido de un XLSX no limita la memoria necesaria. Recalcular el arreglo de resultados por cada fila insertada añade un costo cuadrático y se realiza una consulta de existencia por fila.

Las exportaciones cargan conjuntos completos; el ZIP convierte secuencialmente y utiliza `addFromString`. Los controladores intentan elevar memoria a 1 o 2 GB y quitar el límite de ejecución, lo que no evita límites del servidor web ni agotar trabajadores. Establecer límites, procesar lotes y llevar los trabajos grandes a una cola con progreso, cancelación y descarga posterior.

### M10 Listado y reportes aplican búsquedas diferentes

**Evidencia:** `RevisorController.php:38`; `RevisorEmpleadoList.vue:877` y `:1995`; `ReporteCvController.php:77`.

El servidor devuelve `puesto`, mientras el filtro local consulta `puesto_actual`. La búsqueda del listado en servidor tampoco incluye puesto. El reporte por estatus permite buscar además por correo, puesto y unidad. Un nombre completo puede coincidir con la cadena concatenada de Vue pero no con las columnas individuales consultadas por el servidor.

El servidor devuelve todos los resultados y la paginación es local. El listado ya descarta respuestas antiguas mediante un identificador de petición, una protección útil que conviene conservar. Unificar contrato y reglas de búsqueda entre listado y reporte e introducir paginación de servidor si aumenta la plantilla.

### M11 Las modificaciones de secciones no actualizan la fecha global

**Evidencia:** modelos `CvExperienciaLaboral`, `CvEstudiosAcademicos` y `CvCursosCapacitaciones`, con `timestamps=false`; filtros de `ReporteCvController.php:299` y `RevisorPdfController.php:105`.

Los guardados de experiencias y estudios no actualizan `tbl_empleados.actualizado_en`. Guardar cursos sin enviar tampoco lo hace. El ZIP y el Excel de aprobados se filtran por esa fecha global; una modificación de contenido puede no aparecer en el periodo esperado. Una modificación de correo o puesto, en cambio, puede mover al expediente de periodo sin representar una nueva aprobación.

Definir y separar fecha de edición, envío y aprobación. Publicar o exportar una versión aprobada identificable y actualizar una marca de contenido de manera consistente.

### M12 Folios con auditoría mutable y errores manuales sin traducir

**Evidencia:** `CvFolioService.php:98`, `:170`; `RevisorController.php:333`.

Hay bloqueos por empleado y secuencia y restricciones únicas reales por folio y empleado: son controles positivos. Sin embargo, `ensureFolioRow` reescribe `created_at`, origen y fecha de asignación al aprobar de nuevo o cambiar el folio, sin conservar el historial ni llenar `asignado_por_user_id`. Un folio ya existente mayor que el contador no eleva la secuencia en el camino de aprobación.

Los conflictos de folio manual se lanzan como `RuntimeException` y no se traducen en una respuesta de validación. Tras la transacción del servicio, el controlador vuelve a guardar el folio desde una instancia cargada antes; otra operación concurrente puede intercalarse y desalinear las tablas. Esta carrera no se ejecutó en paralelo.

Mantener una sola escritura atómica, errores de negocio controlados, contador reconciliado e historial de cambios con actor. Añadir pruebas de dos aprobaciones simultáneas y de cambio manual concurrente.

### M13 Selección de estudios y orden distintos entre documentos

**Evidencia:** `RevisorController.php:91`, `WizardController.php:293`, `CvFichaPdfService.php:708`, `ReporteCvController.php:321`.

El modelo lógico espera un estudio por empleado, pero no hay restricción única por `id_tbl_empleados`. Dos primeros guardados simultáneos pueden crear filas distintas. El detalle obtiene la primera, el PDF la de mayor ID y Excel usa `keyBy`, de modo que la fila elegida no está unificada. Hoy no hay duplicados en la base examinada.

Las experiencias del detalle y Excel se ordenan por `orden`; el PDF selecciona hasta tres por inicio más reciente y desempata por ID. Los cursos del PDF se ordenan por fecha interpretada, mientras el detalle usa `orden`. Definir si la diferencia es intencional, aplicarla consistentemente y añadir la unicidad del estudio si se mantiene ese modelo.

### M14 ZIP parcial sin manifestar sus omisiones

**Evidencia:** `RevisorPdfController.php:157`, `:199` y `:237`.

Si falla un empleado se registra el error, pero se entrega el ZIP siempre que al menos un PDF se haya agregado. El archivo no contiene un manifiesto con esperados, incluidos y fallidos, por lo que puede interpretarse como completo. El nombre temporal usa segundos y periodo, sin identificador aleatorio; dos descargas iguales en el mismo segundo pueden interferirse.

Asignar una ruta exclusiva a cada trabajo y proporcionar un resultado verificable con recuentos y omisiones. Decidir si una falla parcial impide la entrega o genera un paquete identificado explícitamente como parcial.

### M15 Limpieza incompleta de temporales y registro de información personal

**Evidencia:** `CvFichaPdfService.php:174`, `:294` y `:468`; `RevisorPdfController.php:203`; almacenamiento de previews.

La limpieza del conversor se invoca en algunos caminos, pero no está en un `finally` que cubra excepciones tempranas o un timeout de `Process::run`. Los documentos pueden permanecer si una descarga se interrumpe antes de la eliminación. Los logs de PDF incluyen CURP o rutas que la contienen; el correo ya usa enmascaramiento, por lo que el tratamiento no es uniforme.

Aplicar limpieza garantizada y recolección de archivos vencidos, establecer retención de previews y logs y registrar identificadores internos en lugar de CURP completa cuando sea suficiente.

## Mantenimiento y configuración

### Configuración local y ejemplo de despliegue

La instancia examinada tiene entorno `local`, depuración activa, sesión en archivos, cookie sin marca HTTPS, caché en archivos, cola síncrona y correo SMTP. Estos valores son compatibles con un entorno local, pero deben comprobarse en el despliegue real antes de actualizarlo; no acreditan la configuración de producción.

`.env.example` mezcla nombres y rutas de un proyecto anterior, parámetros repetidos de correo, transporte `log`, valores de ejemplo para credenciales e integraciones sin consumidores identificados. Reproducir ese archivo puede producir una instalación que no envía correos y usa rutas incorrectas. `config/session.php` repite `domain` y `secure`. `config/cors.php` no utiliza los parámetros de credenciales y tiempo máximo declarados en el ejemplo y trata los orígenes como un único valor.

El README contiene únicamente un título. Documentar requisitos, esquema y catálogos iniciales, plantilla DOCX, LibreOffice y fuentes, permisos de almacenamiento, correo, compilación, despliegue, respaldo, restauración y variables realmente soportadas. El servicio PDF acepta varias rutas y esquemas históricos; esa tolerancia ayuda a instalaciones antiguas, pero también puede ocultar una tabla equivocada por `search_path` o columnas ausentes sustituidas por vacíos.

### Interfaz y código heredado

El wizard supera 2.400 líneas y el listado supera 2.000. Autenticación, formularios, llamadas de red, modales y reglas de negocio están concentrados en componentes grandes. Todos los módulos se importan desde `app.js`, incluido el compilador de plantillas de Vue. Hay importaciones de Bootstrap por más de una vía y manejadores de respaldo en Blade; conviene comprobar el ciclo de vida de modales al dividir componentes.

Los catálogos iniciales usan `Promise.allSettled`, pero los rechazos individuales no muestran una explicación al usuario. Los combos dependientes no descartan respuestas antiguas al cambiar rápidamente de selección. La gestión global de expiración de sesión está comentada; deben tratarse claramente los códigos 401 y 419. En el login, `clearErrors` busca `.text-danger`, mientras los contenedores de mensajes usan `.text-error`, por lo que pueden quedar errores anteriores.

Las vistas HTML `resources/views/cv/ficha.blade.php` y `resources/views/revisor/cv-pdf.blade.php` no son las usadas por la generación actual basada en DOCX. Modificarlas no actualiza la salida real. El cargador de rutas depende de una profundidad fija con `glob`; al mover un módulo de carpeta puede dejar de registrarse sin un error evidente. Verificar el manifiesto de rutas tras cualquier reorganización.

## Integraciones y límites comprobados

| Integración | Situación encontrada | Comprobación necesaria para una actualización |
| --- | --- | --- |
| PostgreSQL | Conexión y consultas de solo lectura satisfactorias. Uso de esquemas y SQL específico de PostgreSQL. | Restauración de copia, restricciones, historial de migraciones, bloqueo y rendimiento con el motor real. |
| SMTP | Mailable y plantilla de rechazo existentes; transporte configurado como SMTP localmente. | Mensaje de prueba autorizado, TLS, remitente, destinatario correcto, enlace de retorno y reintentos. No se enviaron mensajes durante la auditoría. |
| LibreOffice | Binario y plantilla configurados presentes; conversión sintética satisfactoria. | Paginación y fuentes, texto largo y caracteres especiales, concurrencia, timeout, aislamiento y permisos del usuario del servidor web. La prueba CLI no acredita estos últimos. |
| Excel | Importación XLS/XLSX y exportación mediante PhpSpreadsheet. | Archivo real del layout, variantes de encabezados, datos extensos, fórmulas, tipos de celdas, duplicados y límites de recursos. |
| Sesión y CSRF | Middleware web y mecanismos de Laravel presentes; regeneración de sesión en login e invalidación en logout. | Navegador real, cookie HTTPS en despliegue, expiración, 419 y acceso a rutas con distintos roles. |
| Alfresco, OneDrive y AWS | Hay parámetros, un manual público de rclone/OneDrive y configuración genérica de S3. No se identificó un flujo de negocio implementado que los consuma en controladores o servicios. | No asumir sincronización o respaldo por su sola presencia. Revisar tareas y configuración externas al repositorio si forman parte de la operación. |

## Cobertura actual y regresiones necesarias

Las pruebas actuales comprueban middleware en algunas rutas, rechazo de invitado por rol, límite de login, aspectos de migraciones y rollback de carga masiva, confirmación básica y ordenación de experiencias y cursos del PDF. La prueba unitaria de ejemplo no verifica comportamiento de negocio. Las pruebas de base crean esquemas mínimos en SQLite y no ejecutan la instalación completa en PostgreSQL.

| Área | Escenarios que deben incorporarse antes de modificarla |
| --- | --- |
| Identidad | Sin autorización, autorización de otro empleado, expiración y reutilización de token o sesión, cambio de correo y minimización de respuesta. |
| Captura | Recuperación completa, cambios parciales, caracteres especiales, límites exactos y referencias a catálogos inactivos o inexistentes. |
| Integridad | Falla después de borrar y antes de completar inserciones; dos guardados del mismo expediente; recuperación de la versión anterior. |
| Estados | Impedir envío incompleto, transición indebida, edición directa de aprobado y aprobación de información no revisada. |
| Rechazo | Motivo obligatorio, correo actual frente a histórico, consulta de tokens fallida, transporte caído y reintento sin duplicar la operación. |
| Roles | Usuario activo e inactivo, ausencia de roles, asignación inactiva y cada operación permitida por rol. |
| Folios | Unicidad, aprobación repetida, conflicto manual, contador desfasado, actor e historial y solicitudes simultáneas. |
| Carga masiva | Archivo corrupto, encabezados alternativos, primera quincena de filas de encabezado, largos máximos, duplicados internos y en base, reintento y confirmación concurrente. |
| Excel | Texto interpretado como cadena, correspondencia listado y reporte, consistencia del folio entre hojas y rangos de fechas estrictos. |
| PDF y ZIP | XML válido, archivo exacto por empleado, conversión fallida con otros PDF presentes, ejecución concurrente y manifestación de fallos parciales. |
| Migraciones | Instalación vacía y actualización de una copia de la base existente con historial reconciliado, sin pérdida de datos. |
| Operación | Restauración verificable, crecimiento de volumen, timeout, desconexión de descarga, vencimiento de sesión y limpieza de temporales. |

## Secuencia de actualización recomendada

1. **Estabilizar identidad y documentos.** Resolver C01 y C02, el escape XML y las escrituras de texto en Excel. Incorporar reproducciones como regresiones.
2. **Proteger los datos curriculares.** Hacer atómicos los reemplazos, validar completitud y transiciones, recuperar el expediente al reingresar y conservar los campos hoy descartados.
3. **Reconciliar el esquema y sus referencias.** Obtener una copia restaurable, completar migraciones y catálogos, alinear longitudes, estudiar duplicados de correo y fijar las restricciones que correspondan.
4. **Actualizar dependencias en un entorno de ensayo.** Resolver avisos según uso real, conservar archivos de bloqueo y comprobar nuevamente login, importación, correo y conversión.
5. **Consolidar revisión y operación.** Unificar folios y auditoría, notificaciones reintentables e importación idempotente; establecer límites, trabajos en cola y retención.
6. **Validar las próximas modificaciones por dependencia.** Usar la matriz de impacto y la suite de regresión sobre la misma versión de PostgreSQL, PHP y LibreOffice del despliegue objetivo.

Para liberar una actualización que toque estos flujos deben estar satisfechas, como mínimo, estas condiciones: identidad vinculada al expediente; ausencia de selección cruzada de documentos; guardados que conserven la versión previa ante fallos; transición y validación de estados en servidor; instalación y actualización de esquema ensayadas; correspondencia de folios y documentos; respaldo cuya restauración haya sido comprobada; y un procedimiento de reversión compatible con las migraciones aplicadas.

La versión y el alcance de las próximas funcionalidades aún no están definidos en esta solicitud. Esta evaluación establece la línea base y los puntos de impacto; la validación final de cada actualización debe contrastarse con sus requisitos concretos.
