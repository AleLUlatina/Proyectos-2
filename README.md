# PrestaTech: plataforma de préstamos con PHP y MySQL

## Requisitos

- PHP 8.0 o posterior con las extensiones `pdo` y `pdo_mysql`.
- MySQL 8.0+ o MariaDB 10.4+.
- Servidor web con soporte para PHP (por ejemplo, Apache de XAMPP).

No abras `login.php` con `file://` ni uses Live Server: PHP debe ejecutarse en un servidor web.

## Configuración

1. Importa `database.sql` en MySQL. Es seguro volver a ejecutarlo en la base `prestatech`: crea las tablas que falten sin borrar usuarios ni registros.
2. Configura estas variables de entorno para el proceso de PHP:
   - `DB_HOST`: servidor MySQL (por defecto `127.0.0.1`).
   - `DB_PORT`: puerto MySQL (por defecto `3307` para esta instalación de XAMPP; usa `3306` si ese es el puerto de tu XAMPP).
   - `DB_NAME`: base de datos (por defecto `prestatech`).
   - `DB_USER`: usuario de MySQL (por defecto `root`).
   - `DB_PASSWORD`: contraseña de MySQL (por defecto vacía, común en XAMPP local).
3. Sirve la carpeta del proyecto desde Apache o ejecuta `php -S 127.0.0.1:8000` desde ella y abre la página de acceso. En la instalación preparada de XAMPP se puede usar `http://localhost/PrestaTech/login.php`.
4. Crea cuentas de estudiante desde la pestaña **Crear cuenta**. Las contraseñas se guardan usando `password_hash()`.

## Crear la cuenta de administrador

El formulario público siempre crea usuarios con rol `estudiante`; no acepta roles enviados por el navegador. Para crear un administrador, genera un hash en PHP y guarda el hash (nunca la contraseña en texto plano) en MySQL:

```powershell
php -r "echo password_hash(readline('Contraseña del administrador: '), PASSWORD_DEFAULT), PHP_EOL;"
```

Usa el hash resultante en una consulta SQL, sustituyendo el correo, nombre y `HASH_GENERADO`:

```sql
INSERT INTO usuarios (nombre_completo, correo, hash_contrasena, rol, estado)
VALUES ('Administrador', 'admin@universidad.edu', 'HASH_GENERADO', 'administrador', 'activo');
```

El acceso se valida contra el rol y estado almacenados en MySQL. Las cuentas bloqueadas no pueden iniciar sesión. La recuperación de contraseña aún requiere integrar un servicio de correo.

## Funciones

- **Cuentas:** editar nombre, correo, teléfono y contraseña; el administrador puede activar o bloquear cuentas de estudiantes.
- **Inventario:** crear, consultar, editar y retirar equipos. El historial se conserva al retirar un equipo.
- **Préstamos:** los estudiantes consultan disponibilidad y envían solicitudes; pueden cancelar solicitudes pendientes y pedir prórrogas para préstamos entregados.
- **Prevención de conflictos:** el servidor bloquea solicitudes y aprobaciones que se traslapen con otra solicitud pendiente, préstamo aprobado o préstamo entregado. La validación se repite al registrar la entrega.
- **Operación administrativa:** aprobar o rechazar solicitudes, registrar entrega y devolución físicas, revisar prórrogas e incidencias.
- **Alertas:** el panel del estudiante muestra préstamos atrasados y próximos a vencer dentro de los siguientes tres días.
- **Historial:** estudiante y administrador consultan los eventos de solicitudes, aprobaciones, entregas, devoluciones y prórrogas.
- **Reportes:** el panel administrativo exporta las solicitudes y préstamos en CSV y PDF.

## Organización de los archivos

- Administración: `admin/equipos.php`, `admin/usuarios.php`, `admin/solicitudes.php`, `admin/historial.php` y `admin/reportes.php`.
- Estudiante: `estudiante/catalogo.php`, `estudiante/solicitudes.php`, `estudiante/incidentes.php` e `estudiante/historial.php`.
- Los nombres de archivos, tablas, columnas, variables principales y funciones usan español.

## Documentación de funciones PHP

Las funciones principales de la aplicación están definidas en español:

| Función | Descripción |
|---|---|
| `database_connection()` | Abre y devuelve la conexión compartida PDO a MySQL. |
| `app_url($ruta)` | Construye una URL relativa a la carpeta base de PrestaTech. |
| `redirect_to($ruta)` | Redirige al usuario con HTTP 303 y termina la ejecución. |
| `csrf_token()` | Crea o devuelve el token CSRF de la sesión. |
| `require_role($rol)` | Comprueba la sesión, el estado y el rol autorizado del usuario. |
| `authenticate_user($usuario)` | Regenera la sesión y guarda los datos básicos del usuario autenticado. |
| `h($valor)` | Convierte un valor en texto seguro para HTML; es la abreviatura habitual de `htmlspecialchars`. |
| `post_value($clave)` | Lee y limpia un valor enviado mediante POST. |
| `post_raw_value($clave)` | Lee un valor POST sin aplicar recorte de espacios. |
| `valid_date($valor)` | Comprueba que una cadena tenga una fecha válida con formato `AAAA-MM-DD`. |
| `require_post_csrf()` | Valida el método POST y el token CSRF de la solicitud. |
| `set_flash($mensaje, $tipo)` | Guarda un mensaje temporal de éxito, advertencia o error. |
| `render_flash()` | Muestra y elimina el mensaje temporal almacenado en la sesión. |
| `status_badge($estado)` | Genera la etiqueta visual HTML para un estado. |
| `registrar_evento_prestamo($conexion, $solicitudId, $actorId, $tipo, $detalles)` | Registra una acción en el historial de préstamos. |
| `existe_conflicto_prestamo($conexion, $equipoId, $inicio, $devolucion, $exceptoId)` | Detecta traslapes con solicitudes o préstamos activos. |
| `panel_start($titulo, $usuario)` | Muestra el encabezado, navegación y estructura común del panel. |
| `panel_end()` | Cierra la estructura HTML común del panel. |
| `create_report_pdf($filas)` | Genera el contenido PDF de un reporte de préstamos. |

## Convención de la base de datos

Las tablas, columnas y estados principales usan nombres en español. Entre los principales están:

- `usuarios`, `perfiles_usuario` y `equipos`.
- `solicitudes_prestamo`, `eventos_prestamo`, `solicitudes_extension` e `incidentes`.
- Columnas como `nombre_completo`, `correo`, `hash_contrasena`, `rol`, `estado`, `fecha_inicio`, `fecha_devolucion` y `descripcion`.

