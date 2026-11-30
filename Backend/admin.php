<?php
// Inicia o reanuda la sesión PHP en el servidor para verificar el rol del usuario
session_start();

// Incluye la conexión PDO ($pdo) a la base de datos salon_eventos_syl
require_once 'conexion.php';

// Cierra la sesión de administrador si se solicita por GET (?logout=1) y recarga admin.php
if (isset($_GET['logout'])) {
    unset($_SESSION['rol'], $_SESSION['usuario_id'], $_SESSION['usuario_nombre'], $_SESSION['usuario_email']);
    header("Location: admin.php");
    exit();
}

$errorLogin = "";

// Procesa el formulario de acceso directo para administrador cuando no hay sesión válida
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_admin'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $errorLogin = "Por favor ingresá tu correo electrónico y contraseña.";
    } else {
        // Busca el usuario por correo y valida contraseña hasheada + rol Administrador
        $stmtAuth = $pdo->prepare("SELECT id_usuario, nombre, apellido, email, rol, contrasena FROM usuario WHERE email = ? LIMIT 1");
        $stmtAuth->execute([$email]);
        $usuarioAuth = $stmtAuth->fetch(PDO::FETCH_ASSOC);

        if (
            $usuarioAuth &&
            password_verify($password, $usuarioAuth['contrasena']) &&
            $usuarioAuth['rol'] === 'Administrador'
        ) {
            // Guarda los datos de sesión autenticada del administrador
            $_SESSION['usuario_id'] = $usuarioAuth['id_usuario'];
            $_SESSION['usuario_nombre'] = $usuarioAuth['nombre'] . ' ' . $usuarioAuth['apellido'];
            $_SESSION['usuario_email'] = $usuarioAuth['email'];
            $_SESSION['rol'] = 'Administrador';

            header("Location: admin.php");
            exit();
        } else {
            $errorLogin = "Correo o contraseña incorrectos, o la cuenta no tiene permisos de Administrador.";
        }
    }
}

// Bandera booleana que habilita el panel administrativo solo si existe sesión de Administrador
$esAdmin = isset($_SESSION['rol']) && $_SESSION['rol'] === 'Administrador';

// Traduce el parámetro ?status de la URL a un mensaje amigable de confirmación
$mensaje = "";
if ($esAdmin && isset($_GET['status'])) {
    if ($_GET['status'] == 'creado') $mensaje = "¡Salón agregado con éxito!";
    if ($_GET['status'] == 'modificado') $mensaje = "¡Salón modificado con éxito!";
    if ($_GET['status'] == 'eliminado') $mensaje = "¡Salón eliminado con éxito!";
    if ($_GET['status'] == 'servicio_creado') $mensaje = "¡Servicio agregado con éxito!";
    if ($_GET['status'] == 'servicio_modificado') $mensaje = "¡Servicio modificado con éxito!";
    if ($_GET['status'] == 'servicio_eliminado') $mensaje = "¡Servicio eliminado con éxito!";
    if ($_GET['status'] == 'personal_creado') $mensaje = "¡Personal agregado con éxito!";
    if ($_GET['status'] == 'personal_modificado') $mensaje = "¡Personal modificado con éxito!";
    if ($_GET['status'] == 'personal_eliminado') $mensaje = "¡Personal eliminado con éxito!";
    if ($_GET['status'] == 'reserva_actualizada') $mensaje = "¡Estado de la reserva actualizado con éxito!";
}

// Procesa envíos POST del panel (aprobación/rechazo de reservas y operaciones ABM) solo para administradores
if ($esAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['login_admin'])) {
    // ================= PROCESAR ACCIONES DE RESERVA =================
    if (isset($_POST['accion_reserva'])) {
        $idReserva = intval($_POST['id_reserva']);
        $nuevaAccion = $_POST['accion_reserva']; // 'Aprobada' o 'Rechazada'

        // Actualiza el estado de la solicitud en la tabla reserva
        $stmtUpd = $pdo->prepare("UPDATE reserva SET estado = ? WHERE id_reserva = ?");
        $stmtUpd->execute([$nuevaAccion, $idReserva]);
        
        // Sincroniza el estado en la tabla pago asociada a la reserva
        $stmtPagoUpd = $pdo->prepare("UPDATE pago SET estado = ? WHERE id_reserva = ?");
        $stmtPagoUpd->execute([$nuevaAccion, $idReserva]);

        header("Location: admin.php?status=reserva_actualizada");
        exit();
    }

    // ================= ACCIONES DE ABM =================
    if (isset($_POST['accion'])) {
        $accion = $_POST['accion'];

        // SALONES (ABM): Alta, modificación y baja de salones
        if ($accion === 'crear_salon') {
            $nombre = trim($_POST['nombre']);
            $capacidad = intval($_POST['capacidad_maxima']);
            $direccion = trim($_POST['direccion']);
            $precio_base = floatval($_POST['precio_base']);
            $tipo_salon = trim($_POST['tipo_salon']);

            try {
                $stmt = $pdo->prepare("INSERT INTO salon (nombre, capacidad_maxima, direccion, precio_base, tipo_salon, estado) VALUES (?, ?, ?, ?, ?, 'activo')");
                $stmt->execute([$nombre, $capacidad, $direccion, $precio_base, $tipo_salon]);
                header("Location: admin.php?status=creado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al agregar el salón: " . $e->getMessage();
            }
        }

        if ($accion === 'modificar_salon') {
            $id_salon = intval($_POST['id_salon']);
            $nombre = trim($_POST['nombre']);
            $capacidad = intval($_POST['capacidad_maxima']);
            $direccion = trim($_POST['direccion']);
            $precio_base = floatval($_POST['precio_base']);
            $tipo_salon = trim($_POST['tipo_salon']);

            try {
                $stmt = $pdo->prepare("UPDATE salon SET nombre = ?, capacidad_maxima = ?, direccion = ?, precio_base = ?, tipo_salon = ? WHERE id_salon = ?");
                $stmt->execute([$nombre, $capacidad, $direccion, $precio_base, $tipo_salon, $id_salon]);
                header("Location: admin.php?status=modificado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al modificar el salón: " . $e->getMessage();
            }
        }

        if ($accion === 'eliminar_salon') {
            $id_salon = intval($_POST['id_salon']);
            try {
                $stmt = $pdo->prepare("DELETE FROM salon WHERE id_salon = ?");
                $stmt->execute([$id_salon]);
                header("Location: admin.php?status=eliminado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al eliminar el salón (es posible que tenga reservas asociadas).";
            }
        }

        // SERVICIOS (ABM): Alta, modificación y baja de servicios adicionales
        if ($accion === 'crear_servicio') {
            $nombre = trim($_POST['nombre_servicio']);
            $descripcion = trim($_POST['descripcion']);
            $precio_base = floatval($_POST['precio_base']);
            $categoria = trim($_POST['categoria']);

            try {
                $stmt = $pdo->prepare("INSERT INTO servicio (nombre_servicio, descripcion, precio_base, categoria) VALUES (?, ?, ?, ?)");
                $stmt->execute([$nombre, $descripcion, $precio_base, $categoria]);
                header("Location: admin.php?status=servicio_creado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al agregar el servicio: " . $e->getMessage();
            }
        }

        if ($accion === 'modificar_servicio') {
            $id_servicio = intval($_POST['id_servicio']);
            $nombre = trim($_POST['nombre_servicio']);
            $descripcion = trim($_POST['descripcion']);
            $precio_base = floatval($_POST['precio_base']);
            $categoria = trim($_POST['categoria']);

            try {
                $stmt = $pdo->prepare("UPDATE servicio SET nombre_servicio = ?, descripcion = ?, precio_base = ?, categoria = ? WHERE id_servicio = ?");
                $stmt->execute([$nombre, $descripcion, $precio_base, $categoria, $id_servicio]);
                header("Location: admin.php?status=servicio_modificado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al modificar el servicio: " . $e->getMessage();
            }
        }

        if ($accion === 'eliminar_servicio') {
            $id_servicio = intval($_POST['id_servicio']);
            try {
                $stmt = $pdo->prepare("DELETE FROM servicio WHERE id_servicio = ?");
                $stmt->execute([$id_servicio]);
                header("Location: admin.php?status=servicio_eliminado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al eliminar el servicio.";
            }
        }

        // PERSONAL (ABM): Alta, modificación y baja de empleados/staff
        if ($accion === 'crear_personal') {
            $nombre = trim($_POST['nombre']);
            $apellido = trim($_POST['apellido']);
            $dni_cuit = trim($_POST['dni_cuit']);
            $telefono = trim($_POST['telefono']);
            $email = trim($_POST['email']);
            $tipo_personal = trim($_POST['tipo_personal']);

            try {
                $stmt = $pdo->prepare("INSERT INTO personal (nombre, apellido, dni_cuit, telefono, email, tipo_personal) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$nombre, $apellido, $dni_cuit, $telefono, $email, $tipo_personal]);
                header("Location: admin.php?status=personal_creado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al agregar el personal: " . $e->getMessage();
            }
        }

        if ($accion === 'modificar_personal') {
            $id_personal = intval($_POST['id_personal']);
            $nombre = trim($_POST['nombre']);
            $apellido = trim($_POST['apellido']);
            $dni_cuit = trim($_POST['dni_cuit']);
            $telefono = trim($_POST['telefono']);
            $email = trim($_POST['email']);
            $tipo_personal = trim($_POST['tipo_personal']);

            try {
                $stmt = $pdo->prepare("UPDATE personal SET nombre = ?, apellido = ?, dni_cuit = ?, telefono = ?, email = ?, tipo_personal = ? WHERE id_personal = ?");
                $stmt->execute([$nombre, $apellido, $dni_cuit, $telefono, $email, $tipo_personal, $id_personal]);
                header("Location: admin.php?status=personal_modificado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al modificar el personal: " . $e->getMessage();
            }
        }

        if ($accion === 'eliminar_personal') {
            $id_personal = intval($_POST['id_personal']);
            try {
                $stmt = $pdo->prepare("DELETE FROM personal WHERE id_personal = ?");
                $stmt->execute([$id_personal]);
                header("Location: admin.php?status=personal_eliminado");
                exit();
            } catch (PDOException $e) {
                $mensaje = "Error al eliminar el personal.";
            }
        }
    }
}

// Variables para cargar el registro a editar y los listados de tablas del panel
$salonEditar = null;
$servicioEditar = null;
$personalEditar = null;
$salones = [];
$servicios = [];
$personalList = [];
$listadoReservas = [];

// Variable agregada para el filtro único de reservas por fecha del evento (YYYY-MM-DD)
$filtroFecha = trim($_GET['filtro_fecha'] ?? '');
$fechaValida = ($filtroFecha !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtroFecha));

// Variables agregadas para el reporte de número de clientes en la fecha indicada
$reporteClientesFecha = 0;
$reporteTotalReservasFecha = 0;

if ($esAdmin) {
    // Carga datos previos si se solicitó editar un salón, servicio o miembro del personal
    if (isset($_GET['editar'])) {
        $stmtEdit = $pdo->prepare("SELECT * FROM salon WHERE id_salon = ?");
        $stmtEdit->execute([intval($_GET['editar'])]);
        $salonEditar = $stmtEdit->fetch(PDO::FETCH_ASSOC);
    }

    if (isset($_GET['editar_servicio'])) {
        $stmtEditS = $pdo->prepare("SELECT * FROM servicio WHERE id_servicio = ?");
        $stmtEditS->execute([intval($_GET['editar_servicio'])]);
        $servicioEditar = $stmtEditS->fetch(PDO::FETCH_ASSOC);
    }

    if (isset($_GET['editar_personal'])) {
        $stmtEditP = $pdo->prepare("SELECT * FROM personal WHERE id_personal = ?");
        $stmtEditP->execute([intval($_GET['editar_personal'])]);
        $personalEditar = $stmtEditP->fetch(PDO::FETCH_ASSOC);
    }

    // Consulta las listas de salones, servicios y personal para mostrar en las tablas
    $salones = $pdo->query("SELECT * FROM salon")->fetchAll(PDO::FETCH_ASSOC);
    $servicios = $pdo->query("SELECT * FROM servicio")->fetchAll(PDO::FETCH_ASSOC);
    $personalList = $pdo->query("SELECT * FROM personal")->fetchAll(PDO::FETCH_ASSOC);

    // Consulta las reservas combinando datos de salón, cliente y pago; si hay fecha filtrada, aplica WHERE r.fecha_evento = ?
    $sqlReservas = "SELECT r.*, s.nombre as salon_nombre, c.nombre as cliente_nombre, c.telefono, p.metodo_pago, p.estado as estado_pago 
                    FROM reserva r 
                    JOIN salon s ON r.id_salon = s.id_salon 
                    JOIN cliente c ON r.id_cliente = c.id_cliente 
                    LEFT JOIN pago p ON r.id_reserva = p.id_reserva";
    $paramsReservas = [];

    // Filtro por fecha exacta del evento si se indicó una fecha válida
    if ($fechaValida) {
        $sqlReservas .= " WHERE r.fecha_evento = ?";
        $paramsReservas[] = $filtroFecha;
    }

    $sqlReservas .= " ORDER BY r.id_reserva DESC";

    $stmtReservas = $pdo->prepare($sqlReservas);
    $stmtReservas->execute($paramsReservas);
    $listadoReservas = $stmtReservas->fetchAll(PDO::FETCH_ASSOC);

    // Genera el reporte de número de clientes distintos y total de reservas para la fecha seleccionada
    if ($fechaValida) {
        $stmtReporte = $pdo->prepare("SELECT COUNT(DISTINCT id_cliente) AS total_clientes, COUNT(*) AS total_reservas FROM reserva WHERE fecha_evento = ?");
        $stmtReporte->execute([$filtroFecha]);
        $datosReporte = $stmtReporte->fetch(PDO::FETCH_ASSOC);
        $reporteClientesFecha = intval($datosReporte['total_clientes'] ?? 0);
        $reporteTotalReservasFecha = intval($datosReporte['total_reservas'] ?? 0);
    }
}

// Bandera para mantener activa la pestaña de reservas cuando se filtra por fecha
$hayFiltroFecha = $fechaValida;
?>
<!DOCTYPE html>
<html lang="es">
<!-- Cabecera HTML: título, estilos de Bulma, iconos de FontAwesome y hoja de estilos propia -->
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Panel de Administración - Salon_Eventos_SyL</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bulma@0.9.4/css/bulma.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../frontend/styles.css">
</head>
<body class="has-background-light">

  <!-- NAVBAR DE ADMINISTRACIÓN: navegación superior, enlace al sitio público y cierre de sesión -->
  <nav class="navbar is-dark" role="navigation" aria-label="main navigation">
    <div class="container">
      <div class="navbar-brand">
        <a class="navbar-item has-text-weight-bold has-text-warning" href="../frontend/index.html">
          <i class="fas fa-star mr-2"></i> Panel Admin - Salon_Eventos_SyL
        </a>
      </div>
      <div class="navbar-end">
        <div class="navbar-item">
          <a href="../frontend/index.html" class="button is-light is-small mr-2">Volver al Sitio</a>
          <?php if ($esAdmin): ?>
            <a href="admin.php?logout=1" class="button is-danger is-small">Cerrar Sesión</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>

  <?php if (!$esAdmin): ?>
    <!-- Pantalla de acceso restringido: se muestra cuando no hay sesión activa de Administrador -->
    <section class="section">
      <div class="container" style="max-width: 440px;">
        <div class="box p-5">
          <h1 class="title is-4 has-text-centered mb-2">Acceso Restringido</h1> <br>
          <p class="subtitle is-6 has-text-grey has-text-centered mb-4">Ingresá el correo y la contraseña de Administrador.</p>

          <?php if (!empty($errorLogin)): ?>
            <div class="notification is-danger is-light"><?php echo htmlspecialchars($errorLogin, ENT_QUOTES, 'UTF-8'); ?></div>
          <?php endif; ?>

          <!-- Formulario de login del administrador -->
          <form method="POST" action="admin.php">
            <div class="field">
              <label class="label">Correo electrónico</label>
              <div class="control has-icons-left">
                <input class="input" type="email" name="email" required autocomplete="username" placeholder="admin@correo.com">
                <span class="icon is-small is-left"><i class="fas fa-envelope"></i></span>
              </div>
            </div>

            <div class="field">
              <label class="label">Contraseña</label>
              <div class="control has-icons-left">
                <input class="input" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
                <span class="icon is-small is-left"><i class="fas fa-lock"></i></span>
              </div>
            </div>

            <div class="field mt-4">
              <button type="submit" name="login_admin" class="button is-warning is-fullwidth has-text-weight-bold">
                <i class="fas fa-sign-in-alt mr-2"></i> Iniciar Sesión como Admin
              </button>
            </div>
          </form>
        </div>
      </div>
    </section>
  <?php else: ?>
    <!-- CONTENIDO PRINCIPAL: visible únicamente para administradores autenticados -->
    <section class="section">
      <div class="container">
        <h1 class="title is-3 has-text-centered mb-5">Gestión y ABM del Sistema</h1> 

        <?php if (!empty($mensaje)): ?>
          <div class="notification is-success is-light"><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <!-- PESTAÑAS DE NAVEGACIÓN: si se filtró por fecha en reservas, deja activa la pestaña de reservas -->
        <div class="tabs is-boxed is-centered" id="admin-tabs">
          <ul>
            <li class="<?php echo (!$servicioEditar && !$personalEditar && !$hayFiltroFecha) ? 'is-active' : ''; ?>" data-target="abm-salones"><a><i class="fas fa-door-open mr-2"></i> Salones</a></li>
            <li class="<?php echo $servicioEditar ? 'is-active' : ''; ?>" data-target="abm-servicios"><a><i class="fas fa-concierge-bell mr-2"></i> Servicios</a></li>
            <li class="<?php echo $personalEditar ? 'is-active' : ''; ?>" data-target="abm-personal"><a><i class="fas fa-users-cog mr-2"></i> Personal</a></li>
            <li class="<?php echo $hayFiltroFecha ? 'is-active' : ''; ?>" data-target="abm-reservas"><a><i class="fas fa-bell mr-2"></i> Solicitudes de Reserva</a></li>
          </ul>
        </div>

        <!-- SECCIÓN 1: ABM SALONES (formulario de alta/edición y tabla de salones) -->
        <div id="abm-salones" class="abm-content box <?php echo ($servicioEditar || $personalEditar || $hayFiltroFecha) ? 'is-hidden' : ''; ?>">
          <h2 class="title is-4 has-text-warning-dark">Administrar Salones</h2> <br>
          <p class="subtitle is-6">Control de altas, modificaciones y bajas de espacios.</p>

          <form method="POST" class="box mb-5 has-background-white-ter">
            <input type="hidden" name="accion" value="<?php echo $salonEditar ? 'modificar_salon' : 'crear_salon'; ?>">
            <?php if ($salonEditar): ?>
              <input type="hidden" name="id_salon" value="<?php echo $salonEditar['id_salon']; ?>">
              <h3 class="title is-5 mb-3 has-text-info">Modificar Salón (ID: <?php echo $salonEditar['id_salon']; ?>)</h3>
            <?php else: ?>
              <h3 class="title is-5 mb-3">Agregar Nuevo Salón</h3>
            <?php endif; ?>

            <div class="columns is-multiline">
              <div class="column is-4">
                <div class="field">
                  <label class="label">Nombre del Salón</label>
                  <input class="input" type="text" name="nombre" required value="<?php echo $salonEditar ? htmlspecialchars($salonEditar['nombre']) : ''; ?>">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Capacidad Máxima</label>
                  <input class="input" type="number" name="capacidad_maxima" required value="<?php echo $salonEditar ? $salonEditar['capacidad_maxima'] : ''; ?>">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Tipo de Salón</label>
                  <input class="input" type="text" name="tipo_salon" required value="<?php echo $salonEditar ? htmlspecialchars($salonEditar['tipo_salon']) : ''; ?>">
                </div>
              </div>
              <div class="column is-6">
                <div class="field">
                  <label class="label">Dirección</label>
                  <input class="input" type="text" name="direccion" required value="<?php echo $salonEditar ? htmlspecialchars($salonEditar['direccion']) : ''; ?>">
                </div>
              </div>
              <div class="column is-6">
                <div class="field">
                  <label class="label">Precio Base ($)</label>
                  <input class="input" type="number" step="0.01" name="precio_base" required value="<?php echo $salonEditar ? $salonEditar['precio_base'] : ''; ?>">
                </div>
              </div>
              <div class="column is-12">
                <button type="submit" class="button <?php echo $salonEditar ? 'is-info' : 'is-warning'; ?> has-text-weight-bold">
                  <?php echo $salonEditar ? 'Guardar Cambios' : 'Guardar Salón'; ?>
                </button>
                <?php if ($salonEditar): ?>
                  <a href="admin.php" class="button is-light ml-2">Cancelar</a>
                <?php endif; ?>
              </div>
            </div>
          </form>

          <h3 class="title is-5 mt-5">Salones Existentes</h3>
          <div class="table-container">
            <table class="table is-fullwidth is-striped is-hoverable">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Nombre</th>
                  <th>Capacidad</th>
                  <th>Dirección</th>
                  <th>Precio Base</th>
                  <th>Tipo</th>
                  <th class="has-text-centered">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($salones as $salon): ?>
                  <tr>
                    <td><?php echo $salon['id_salon']; ?></td>
                    <td><strong><?php echo htmlspecialchars($salon['nombre']); ?></strong></td>
                    <td><?php echo $salon['capacidad_maxima']; ?> pers.</td>
                    <td><?php echo htmlspecialchars($salon['direccion']); ?></td>
                    <td>$<?php echo number_format($salon['precio_base'], 2, ',', '.'); ?></td>
                    <td><?php echo htmlspecialchars($salon['tipo_salon']); ?></td>
                    <td class="has-text-centered">
                      <a href="admin.php?editar=<?php echo $salon['id_salon']; ?>" class="button is-small is-info mr-1" title="Modificar"><i class="fas fa-edit"></i></a>
                      <form method="POST" style="display:inline;" onsubmit="return confirm('¿Estás seguro de eliminar este salón?');">
                        <input type="hidden" name="accion" value="eliminar_salon">
                        <input type="hidden" name="id_salon" value="<?php echo $salon['id_salon']; ?>">
                        <button type="submit" class="button is-small is-danger" title="Eliminar"><i class="fas fa-trash-alt"></i></button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- SECCIÓN 2: ABM SERVICIOS (formulario de alta/edición y tabla de servicios adicionales) -->
        <div id="abm-servicios" class="abm-content box <?php echo $servicioEditar ? '' : 'is-hidden'; ?>">
          <h2 class="title is-4 has-text-warning-dark">Administrar Servicios Adicionales</h2> <br>
          <p class="subtitle is-6">Controlá los precios y detalles de catering, DJ, decoración y más.</p>

          <form method="POST" class="box mb-5 has-background-white-ter">
            <input type="hidden" name="accion" value="<?php echo $servicioEditar ? 'modificar_servicio' : 'crear_servicio'; ?>">
            <?php if ($servicioEditar): ?>
              <input type="hidden" name="id_servicio" value="<?php echo $servicioEditar['id_servicio']; ?>">
              <h3 class="title is-5 mb-3 has-text-info">Modificar Servicio (ID: <?php echo $servicioEditar['id_servicio']; ?>)</h3>
            <?php else: ?>
              <h3 class="title is-5 mb-3">Agregar Nuevo Servicio</h3>
            <?php endif; ?>

            <div class="columns is-multiline">
              <div class="column is-4">
                <div class="field">
                  <label class="label">Nombre del Servicio</label>
                  <input class="input" type="text" name="nombre_servicio" required value="<?php echo $servicioEditar ? htmlspecialchars($servicioEditar['nombre_servicio']) : ''; ?>" placeholder="Ej: Barra Libre">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Categoría</label>
                  <input class="input" type="text" name="categoria" required value="<?php echo $servicioEditar ? htmlspecialchars($servicioEditar['categoria']) : ''; ?>" placeholder="Ej: Gastronomía">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Precio Base ($)</label>
                  <input class="input" type="number" step="0.01" name="precio_base" required value="<?php echo $servicioEditar ? $servicioEditar['precio_base'] : ''; ?>" placeholder="Ej: 50000">
                </div>
              </div>
              <div class="column is-12">
                <div class="field">
                  <label class="label">Descripción</label>
                  <textarea class="textarea" name="descripcion" placeholder="Detalle del servicio..."><?php echo $servicioEditar ? htmlspecialchars($servicioEditar['descripcion']) : ''; ?></textarea>
                </div>
              </div>
              <div class="column is-12">
                <button type="submit" class="button <?php echo $servicioEditar ? 'is-info' : 'is-warning'; ?> has-text-weight-bold">
                  <?php echo $servicioEditar ? 'Guardar Cambios Servicio' : 'Guardar Servicio'; ?>
                </button>
                <?php if ($servicioEditar): ?>
                  <a href="admin.php" class="button is-light ml-2">Cancelar</a>
                <?php endif; ?>
              </div>
            </div>
          </form>

          <h3 class="title is-5 mt-5">Servicios Existentes</h3>
          <div class="table-container">
            <table class="table is-fullwidth is-striped is-hoverable">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Nombre</th>
                  <th>Categoría</th>
                  <th>Descripción</th>
                  <th>Precio Base</th>
                  <th class="has-text-centered">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($servicios) > 0): ?>
                  <?php foreach ($servicios as $serv): ?>
                    <tr>
                      <td><?php echo $serv['id_servicio']; ?></td>
                      <td><strong><?php echo htmlspecialchars($serv['nombre_servicio']); ?></strong></td>
                      <td><?php echo htmlspecialchars($serv['categoria']); ?></td>
                      <td><?php echo htmlspecialchars($serv['descripcion']); ?></td>
                      <td>$<?php echo number_format($serv['precio_base'], 2, ',', '.'); ?></td>
                      <td class="has-text-centered">
                        <a href="admin.php?editar_servicio=<?php echo $serv['id_servicio']; ?>" class="button is-small is-info mr-1" title="Modificar"><i class="fas fa-edit"></i></a>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('¿Estás seguro de eliminar este servicio?');">
                          <input type="hidden" name="accion" value="eliminar_servicio">
                          <input type="hidden" name="id_servicio" value="<?php echo $serv['id_servicio']; ?>">
                          <button type="submit" class="button is-small is-danger" title="Eliminar"><i class="fas fa-trash-alt"></i></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="6" class="has-text-centered">No hay servicios registrados.</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- SECCIÓN 3: ABM PERSONAL (formulario de alta/edición y tabla de personal) -->
        <div id="abm-personal" class="abm-content box <?php echo $personalEditar ? '' : 'is-hidden'; ?>">
          <h2 class="title is-4 has-text-warning-dark">Administrar Personal</h2> <br>
          <p class="subtitle is-6">Gestioná los empleados, mozos, técnicos y coordinadores del salón.</p>

          <form method="POST" class="box mb-5 has-background-white-ter">
            <input type="hidden" name="accion" value="<?php echo $personalEditar ? 'modificar_personal' : 'crear_personal'; ?>">
            <?php if ($personalEditar): ?>
              <input type="hidden" name="id_personal" value="<?php echo $personalEditar['id_personal']; ?>">
              <h3 class="title is-5 mb-3 has-text-info">Modificar Personal (ID: <?php echo $personalEditar['id_personal']; ?>)</h3>
            <?php else: ?>
              <h3 class="title is-5 mb-3">Agregar Nuevo Personal</h3>
            <?php endif; ?>

            <div class="columns is-multiline">
              <div class="column is-4">
                <div class="field">
                  <label class="label">Nombre</label>
                  <input class="input" type="text" name="nombre" required value="<?php echo $personalEditar ? htmlspecialchars($personalEditar['nombre']) : ''; ?>" placeholder="Ej: Carlos">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Apellido</label>
                  <input class="input" type="text" name="apellido" required value="<?php echo $personalEditar ? htmlspecialchars($personalEditar['apellido']) : ''; ?>" placeholder="Ej: Gómez">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">DNI / CUIT</label>
                  <input class="input" type="text" name="dni_cuit" required value="<?php echo $personalEditar ? htmlspecialchars($personalEditar['dni_cuit']) : ''; ?>" placeholder="Ej: 20-33445566-9">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Teléfono</label>
                  <input class="input" type="text" name="telefono" value="<?php echo $personalEditar ? htmlspecialchars($personalEditar['telefono']) : ''; ?>" placeholder="Ej: 2914556677">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Email</label>
                  <input class="input" type="email" name="email" value="<?php echo $personalEditar ? htmlspecialchars($personalEditar['email']) : ''; ?>" placeholder="Ej: carlos@email.com">
                </div>
              </div>
              <div class="column is-4">
                <div class="field">
                  <label class="label">Tipo / Rol de Personal</label>
                  <input class="input" type="text" name="tipo_personal" value="<?php echo $personalEditar ? htmlspecialchars($personalEditar['tipo_personal']) : ''; ?>" placeholder="Ej: Parrillero / Animador">
                </div>
              </div>
              <div class="column is-12">
                <button type="submit" class="button <?php echo $personalEditar ? 'is-info' : 'is-warning'; ?> has-text-weight-bold">
                  <?php echo $personalEditar ? 'Guardar Cambios Personal' : 'Guardar Personal'; ?>
                </button>
                <?php if ($personalEditar): ?>
                  <a href="admin.php" class="button is-light ml-2">Cancelar</a>
                <?php endif; ?>
              </div>
            </div>
          </form>

          <h3 class="title is-5 mt-5">Personal Registrado</h3>
          <div class="table-container">
            <table class="table is-fullwidth is-striped is-hoverable">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Nombre y Apellido</th>
                  <th>DNI / CUIT</th>
                  <th>Teléfono</th>
                  <th>Email</th>
                  <th>Rol / Tipo</th>
                  <th class="has-text-centered">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($personalList) > 0): ?>
                  <?php foreach ($personalList as $p): ?>
                    <tr>
                      <td><?php echo $p['id_personal']; ?></td>
                      <td><strong><?php echo htmlspecialchars($p['nombre'] . ' ' . $p['apellido']); ?></strong></td>
                      <td><?php echo htmlspecialchars($p['dni_cuit']); ?></td>
                      <td><?php echo htmlspecialchars($p['telefono']); ?></td>
                      <td><?php echo htmlspecialchars($p['email']); ?></td>
                      <td><span class="tag is-info is-light"><?php echo htmlspecialchars($p['tipo_personal']); ?></span></td>
                      <td class="has-text-centered">
                        <a href="admin.php?editar_personal=<?php echo $p['id_personal']; ?>" class="button is-small is-info mr-1" title="Modificar"><i class="fas fa-edit"></i></a>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('¿Estás seguro de eliminar este empleado?');">
                          <input type="hidden" name="accion" value="eliminar_personal">
                          <input type="hidden" name="id_personal" value="<?php echo $p['id_personal']; ?>">
                          <button type="submit" class="button is-small is-danger" title="Eliminar"><i class="fas fa-trash-alt"></i></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="7" class="has-text-centered">No hay personal registrado.</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- SECCIÓN 4: GESTIÓN DE RESERVAS (filtro por fecha, reporte de clientes en esa fecha y listado de solicitudes) -->
        <div id="abm-reservas" class="abm-content box <?php echo $hayFiltroFecha ? '' : 'is-hidden'; ?>">
          <h2 class="title is-4 has-text-warning-dark">Notificaciones de Solicitudes de Reserva</h2><br>
          <p class="subtitle is-6">Revisá las peticiones de los clientes, qué salón solicitaron, cuándo y tomá acción.</p>

          <!-- FILTRO POR FECHA DEL EVENTO: permite consultar las reservas y el reporte de clientes de una fecha -->
          <form method="GET" action="admin.php" id="form-filtros-reservas" class="box mb-5 has-background-white-ter">
            <div class="columns is-vcentered is-multiline">
              <div class="column is-5">
                <div class="field">
                  <label class="label" for="filtro_fecha">Fecha del Evento</label>
                  <div class="control">
                    <input
                      class="input"
                      type="date"
                      id="filtro_fecha"
                      name="filtro_fecha"
                      value="<?php echo htmlspecialchars($filtroFecha, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                  </div>
                </div>
              </div>

              <div class="column is-7">
                <div class="field is-grouped mt-4">
                  <div class="control">
                    <button type="submit" class="button is-warning has-text-weight-bold">
                      <i class="fas fa-filter mr-1"></i> Filtrar y Generar Reporte
                    </button>
                  </div>
                  <div class="control">
                    <a href="admin.php" id="btn-limpiar-filtros" class="button is-light">
                      <i class="fas fa-eraser mr-1"></i> Limpiar
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </form>

          <!-- REPORTE DE CLIENTES EN LA FECHA SELECCIONADA: muestra la cantidad de clientes distintos y reservas en esa fecha -->
          <div id="reporte-clientes-fecha" class="notification is-info is-light mb-5">
            <?php if ($fechaValida): ?>
              <p class="has-text-weight-bold mb-1">
                <i class="fas fa-chart-bar mr-1"></i>
                Reporte de Clientes — Fecha: <?php echo htmlspecialchars($filtroFecha, ENT_QUOTES, 'UTF-8'); ?>
              </p>
              <p>
                Número de clientes en esta fecha: <strong><?php echo $reporteClientesFecha; ?></strong>
                 | 
                Reservas registradas en esta fecha: <strong><?php echo $reporteTotalReservasFecha; ?></strong>
              </p>
            <?php else: ?>
              <p class="has-text-weight-bold mb-1">
                <i class="fas fa-chart-bar mr-1"></i>
                Reporte de Clientes por Fecha
              </p>
              <p>Seleccioná una <strong>Fecha del Evento</strong> y presioná <strong>Filtrar y Generar Reporte</strong> para ver el número de clientes en esa fecha.</p>
            <?php endif; ?>
          </div>

          <div class="table-container">
            <table class="table is-fullwidth is-striped is-hoverable" id="tabla-reservas">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Cliente / Teléfono</th>
                  <th>Salón Solicitado</th>
                  <th>Fecha del Evento</th>
                  <!-- Columna agregada para visualizar la cantidad de invitados -->
                  <th>Invitados</th>
                  <th>Método de Pago</th>
                  <th>Estado</th>
                  <th class="has-text-centered">Acciones (Aceptar / Rechazar)</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($listadoReservas) > 0): ?>
                  <?php foreach ($listadoReservas as $res): ?>
                    <tr>
                      <td><?php echo $res['id_reserva']; ?></td>
                      <td><strong><?php echo htmlspecialchars($res['cliente_nombre']); ?></strong><br><small><?php echo htmlspecialchars($res['telefono']); ?></small></td>
                      <td><?php echo htmlspecialchars($res['salon_nombre']); ?></td>
                      <td><?php echo htmlspecialchars($res['fecha_evento']); ?></td>
                      <!-- Muestra la cantidad de invitados registrada en la reserva -->
                      <td><span class="tag is-info is-light"><?php echo intval($res['cantidad_invitados']); ?> pers.</span></td>
                      <td><span class="tag is-light"><?php echo ucfirst($res['metodo_pago'] ?? 'efectivo'); ?></span></td>
                      <td>
                        <span class="tag <?php echo ($res['estado'] == 'Aprobada') ? 'is-success' : (($res['estado'] == 'Rechazada') ? 'is-danger' : 'is-warning'); ?>">
                          <?php echo $res['estado']; ?>
                        </span>
                      </td>
                      <td class="has-text-centered">
                        <?php if ($res['estado'] == 'Pendiente'): ?>
                          <form method="POST" style="display:inline;">
                            <input type="hidden" name="id_reserva" value="<?php echo $res['id_reserva']; ?>">
                            <button type="submit" name="accion_reserva" value="Aprobada" class="button is-small is-success mr-1" title="Aceptar Reserva">
                              <i class="fas fa-check mr-1"></i> Aceptar
                            </button>
                            <button type="submit" name="accion_reserva" value="Rechazada" class="button is-small is-danger" title="Rechazar Reserva">
                              <i class="fas fa-times mr-1"></i> Rechazar
                            </button>
                          </form>
                        <?php else: ?>
                          <span class="tag is-light">Procesada</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <!-- colspan actualizado a 8 por la columna adicional de Invitados -->
                    <td colspan="8" class="has-text-centered">No hay solicitudes de reserva registradas con ese criterio.</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </section>

    <!-- SCRIPT PARA CAMBIAR ENTRE PESTAÑAS: muestra el bloque correspondiente al hacer clic en cada tab -->
    <script>
      document.querySelectorAll('#admin-tabs li').forEach(tab => {
        tab.addEventListener('click', function() {
          document.querySelectorAll('#admin-tabs li').forEach(item => item.classList.remove('is-active'));
          this.classList.add('is-active');

          const target = this.getAttribute('data-target');
          document.querySelectorAll('.abm-content').forEach(content => {
            content.classList.add('is-hidden');
          });
          document.getElementById(target).classList.remove('is-hidden');
        });
      });

      // Limpia el filtro de fecha de reservas y recarga el listado sin parámetros GET
      const btnLimpiarFiltros = document.getElementById('btn-limpiar-filtros');
      if (btnLimpiarFiltros) {
        btnLimpiarFiltros.addEventListener('click', function(e) {
          e.preventDefault();
          document.getElementById('filtro_fecha').value = '';
          window.location.href = 'admin.php';
        });
      }
    </script>
  <?php endif; ?>
</body>
</html>