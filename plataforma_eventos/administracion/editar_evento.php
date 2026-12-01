
<?php
session_start();

require_once "../config/conexion.php";

// ==========================================
// 1. SEGURIDAD Y PERMISOS
// ==========================================

if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../autenticacion/login.php");
    exit;
}

if (!isset($_SESSION["rol"]) || $_SESSION["rol"] !== "admin") {
    header("Location: ../index.php?acceso=denegado");
    exit;
}

// ==========================================
// 2. IDENTIFICAR EVENTO
// ==========================================

$id_evento = filter_input(INPUT_GET, "id_evento", FILTER_VALIDATE_INT);

if (!$id_evento || $id_evento <= 0) {
    header("Location: eventos.php?error=id_invalido");
    exit;
}

// Token CSRF
if (empty($_SESSION["token_eventos"])) {
    $_SESSION["token_eventos"] = bin2hex(random_bytes(32));
}

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

// ==========================================
// 3. BUSCAR EVENTO
// ==========================================

$consulta = $conexion->prepare(
    "SELECT * FROM eventos WHERE id_evento = ?"
);

$consulta->execute([$id_evento]);

$evento = $consulta->fetch(PDO::FETCH_ASSOC);

if (!$evento) {
    header("Location: eventos.php?error=no_encontrado");
    exit;
}

// ==========================================
// 4. CARGAR DATOS ACTUALES
// ==========================================

$errores = [];

$titulo = $evento["titulo"];
$descripcion = $evento["descripcion"];
$categoria = $evento["categoria"];
$fecha = $evento["fecha"];
$hora = substr($evento["hora"], 0, 5);
$ubicacion = $evento["ubicacion"];
$cupo_maximo = $evento["cupo_maximo"];
$estado = $evento["estado"];

$categorias = [
    "Teatro",
    "Música",
    "Danza",
    "Arte",
    "Exposición",
    "Charla",
    "Taller",
    "Festival",
    "Otro"
];

// ==========================================
// 5. PROCESAR FORMULARIO
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validar CSRF
    if (
        !isset($_POST["token"]) ||
        !hash_equals($_SESSION["token_eventos"], $_POST["token"])
    ) {
        die("Solicitud no válida.");
    }

    // Recibir datos
    $titulo = trim($_POST["titulo"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");
    $categoria = trim($_POST["categoria"] ?? "");
    $fecha = $_POST["fecha"] ?? "";
    $hora = $_POST["hora"] ?? "";
    $ubicacion = trim($_POST["ubicacion"] ?? "");

    $cupo_maximo = filter_var(
        $_POST["cupo_maximo"] ?? "",
        FILTER_VALIDATE_INT
    );

    $estado = $_POST["estado"] ?? "";

    // ======================================
    // 6. VALIDACIONES
    // ======================================

    if ($titulo === "") {
        $errores[] = "El título es obligatorio.";
    }

    if (mb_strlen($titulo) > 150) {
        $errores[] = "El título no puede superar los 150 caracteres.";
    }

    if ($descripcion === "") {
        $errores[] = "La descripción es obligatoria.";
    }

    if (!in_array($categoria, $categorias, true)) {
        $errores[] = "Seleccioná una categoría válida.";
    }

    $fechaValida = DateTime::createFromFormat("!Y-m-d", $fecha);

    if (!$fechaValida || $fechaValida->format("Y-m-d") !== $fecha) {
        $errores[] = "Ingresá una fecha válida.";
    }

    $horaValida = DateTime::createFromFormat("!H:i", $hora);

    if (!$horaValida || $horaValida->format("H:i") !== $hora) {
        $errores[] = "Ingresá una hora válida.";
    }

    if ($ubicacion === "" || mb_strlen($ubicacion) > 200) {
        $errores[] = "Ingresá una ubicación válida (máximo 200 caracteres).";
    }

    if ($cupo_maximo === false || $cupo_maximo <= 0) {
        $errores[] = "El cupo máximo debe ser mayor a cero.";
    }

    if (!in_array($estado, ["publicado", "cancelado", "finalizado"], true)) {
        $errores[] = "El estado seleccionado no es válido.";
    }

    // ======================================
    // 7. VALIDAR IMAGEN
    // ======================================

    $nombreImagen = null;
    $rutaDestino = null;
    $archivoTemporal = null;

    if (
        isset($_FILES["imagen"]) &&
        $_FILES["imagen"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES["imagen"]["error"] !== UPLOAD_ERR_OK) {

            $errores[] = "No se pudo cargar la imagen.";

        } elseif ($_FILES["imagen"]["size"] > 5 * 1024 * 1024) {

            $errores[] = "La imagen no puede superar los 5 MB.";

        } else {

            $archivoTemporal = $_FILES["imagen"]["tmp_name"];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $tipo = $finfo->file($archivoTemporal);

            $formatosPermitidos = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (!isset($formatosPermitidos[$tipo])) {

                $errores[] = "Solo se permiten imágenes JPG, PNG o WEBP.";

            } else {

                $nombreImagen = bin2hex(random_bytes(16))
                    . "." . $formatosPermitidos[$tipo];

                $carpetaDestino = "../uploads/eventos/";

                if (!is_dir($carpetaDestino) || !is_writable($carpetaDestino)) {

                    $errores[] = "La carpeta de imágenes no existe o no tiene permisos de escritura.";

                } else {

                    $rutaDestino = $carpetaDestino . $nombreImagen;
                }
            }
        }
    }

    // ======================================
    // 8. ACTUALIZAR EVENTO
    // ======================================

    if (empty($errores)) {

        $imagenAnterior = null;
        $imagenNuevaGuardada = false;

        try {

            $conexion->beginTransaction();

            // Bloquear registro mientras se actualiza
            $consulta = $conexion->prepare(
                "SELECT cupo_maximo, cupos_disponibles, imagen
                 FROM eventos
                 WHERE id_evento = ?
                 FOR UPDATE"
            );

            $consulta->execute([$id_evento]);

            $datosActuales = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$datosActuales) {
                throw new Exception("El evento ya no existe.");
            }

            // Calcular cuántos cupos están ocupados.
            $reservados = (int)$datosActuales["cupo_maximo"]
                        - (int)$datosActuales["cupos_disponibles"];

            if ($reservados < 0) {
                throw new Exception("Los cupos actuales contienen datos inconsistentes.");
            }

            // No permitir un máximo inferior a las reservas existentes.
            if ($cupo_maximo < $reservados) {
                throw new Exception(
                    "No podés establecer un cupo máximo de "
                    . $cupo_maximo
                    . " porque ya existen "
                    . $reservados
                    . " cupos reservados."
                );
            }

            // Calcular cupos disponibles nuevos.
            $cuposDisponibles = $cupo_maximo - $reservados;

            $imagenAnterior = $datosActuales["imagen"];

            // Si se seleccionó una imagen nueva, guardarla.
            if ($nombreImagen !== null) {

                if (!move_uploaded_file($archivoTemporal, $rutaDestino)) {
                    throw new Exception("No se pudo guardar la nueva imagen.");
                }

                $imagenNuevaGuardada = true;

                $imagenFinal = $nombreImagen;

            } else {

                // Conservar imagen anterior.
                $imagenFinal = $imagenAnterior;
            }

            // Actualizar datos
            $sql = "UPDATE eventos SET
                        titulo = ?,
                        descripcion = ?,
                        categoria = ?,
                        fecha = ?,
                        hora = ?,
                        ubicacion = ?,
                        cupo_maximo = ?,
                        cupos_disponibles = ?,
                        imagen = ?,
                        estado = ?
                    WHERE id_evento = ?";

            $consulta = $conexion->prepare($sql);

            $consulta->execute([
                $titulo,
                $descripcion,
                $categoria,
                $fecha,
                $hora,
                $ubicacion,
                $cupo_maximo,
                $cuposDisponibles,
                $imagenFinal,
                $estado,
                $id_evento
            ]);

            $conexion->commit();

            // Eliminar imagen anterior solamente después
            // de confirmar la actualización.
            if (
                $nombreImagen !== null &&
                !empty($imagenAnterior)
            ) {

                $rutaAnterior = "../uploads/eventos/"
                    . basename($imagenAnterior);

                if (is_file($rutaAnterior)) {
                    unlink($rutaAnterior);
                }
            }

            header("Location: eventos.php?mensaje=actualizado");
            exit;

        } catch (Throwable $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            // Eliminar imagen nueva si la operación falló.
            if (
                $imagenNuevaGuardada &&
                $rutaDestino !== null &&
                is_file($rutaDestino)
            ) {
                unlink($rutaDestino);
            }

            if (str_contains($e->getMessage(), "No podés establecer")) {
                $errores[] = $e->getMessage();
            } else {
                $errores[] = "No se pudo actualizar el evento. Revisá la configuración de la base de datos.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Editar evento | Resistencia Cultura</title>

    <link rel="stylesheet" href="../assets/css/estilos.css">

    <style>

        .formulario-evento {
            max-width: 850px;
            margin: 35px auto;
            padding: 30px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.10);
        }

        .formulario-evento .campo {
            margin-bottom: 20px;
        }

        .formulario-evento label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .formulario-evento input,
        .formulario-evento textarea,
        .formulario-evento select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font-size: 15px;
            box-sizing: border-box;
        }

        .formulario-evento textarea {
            min-height: 130px;
            resize: vertical;
        }

        .errores {
            background: #ffe5e5;
            color: #a00000;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .imagen-actual {
            margin-top: 12px;
        }

        .imagen-actual img {
            width: 100%;
            max-width: 300px;
            height: 180px;
            object-fit: cover;
            border-radius: 10px;
            display: block;
            margin-top: 10px;
        }

        .acciones-formulario {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

    </style>

</head>

<body>

<header>

    <nav class="navbar">

        <div class="logos">
            <h2>RESISTENCIA <span>CULTURA</span></h2>
        </div>

        <div class="menu">
            <a href="index.php">Panel principal</a>
            <a href="eventos.php">Volver a eventos</a>
            <a href="../autenticacion/logout.php">Cerrar sesión</a>
        </div>

    </nav>

</header>

<main class="seccion">

    <div class="formulario-evento">

        <h1>Editar evento</h1>

        <p>Modificá la información de esta actividad cultural.</p>

        <?php if (!empty($errores)): ?>

            <div class="errores">

                <strong>Revisá los siguientes errores:</strong>

                <ul>
                    <?php foreach ($errores as $error): ?>
                        <li><?php echo escapar($error); ?></li>
                    <?php endforeach; ?>
                </ul>

            </div>

        <?php endif; ?>

        <form
            method="POST"
            enctype="multipart/form-data"
            action="editar_evento.php?id_evento=<?php echo (int)$id_evento; ?>"
        >

            <input
                type="hidden"
                name="token"
                value="<?php echo escapar($_SESSION["token_eventos"]); ?>"
            >

            <div class="campo">

                <label for="titulo">Nombre del evento *</label>

                <input
                    type="text"
                    id="titulo"
                    name="titulo"
                    maxlength="150"
                    value="<?php echo escapar($titulo); ?>"
                    required
                >

            </div>

            <div class="campo">

                <label for="descripcion">Descripción *</label>

                <textarea
                    id="descripcion"
                    name="descripcion"
                    required
                ><?php echo escapar($descripcion); ?></textarea>

            </div>

            <div class="campo">

                <label for="categoria">Categoría *</label>

                <select id="categoria" name="categoria" required>

                    <option value="">Seleccionar categoría</option>

                    <?php foreach ($categorias as $cat): ?>

                        <option
                            value="<?php echo escapar($cat); ?>"
                            <?php echo $categoria === $cat ? "selected" : ""; ?>
                        >
                            <?php echo escapar($cat); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="campo">

                <label for="fecha">Fecha *</label>

                <input
                    type="date"
                    id="fecha"
                    name="fecha"
                    value="<?php echo escapar($fecha); ?>"
                    required
                >

            </div>

            <div class="campo">

                <label for="hora">Hora *</label>

                <input
                    type="time"
                    id="hora"
                    name="hora"
                    value="<?php echo escapar($hora); ?>"
                    required
                >

            </div>

            <div class="campo">

                <label for="ubicacion">Ubicación *</label>

                <input
                    type="text"
                    id="ubicacion"
                    name="ubicacion"
                    maxlength="200"
                    value="<?php echo escapar($ubicacion); ?>"
                    required
                >

            </div>

            <div class="campo">

                <label for="cupo_maximo">Cupo máximo *</label>

                <input
                    type="number"
                    id="cupo_maximo"
                    name="cupo_maximo"
                    min="1"
                    value="<?php echo escapar($cupo_maximo); ?>"
                    required
                >

                <small>
                    Los cupos ya reservados se conservarán automáticamente.
                </small>

            </div>

            <div class="campo">

                <label>Imagen actual</label>

                <div class="imagen-actual">

                    <?php if (!empty($evento["imagen"])): ?>

                        <img
                            src="../uploads/eventos/<?php echo rawurlencode(basename($evento["imagen"])); ?>"
                            alt="Imagen actual del evento"
                        >

                    <?php else: ?>

                        <p>Este evento todavía no tiene una imagen.</p>

                    <?php endif; ?>

                </div>

            </div>

            <div class="campo">

                <label for="imagen">Cambiar imagen</label>

                <input
                    type="file"
                    id="imagen"
                    name="imagen"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >

                <small>
                    Si no seleccionás una imagen nueva, se conservará la actual.
                    JPG, PNG y WEBP. Máximo 5 MB.
                </small>

            </div>

            <div class="campo">

                <label for="estado">Estado del evento *</label>

                <select id="estado" name="estado" required>

                    <option value="publicado"
                        <?php echo $estado === "publicado" ? "selected" : ""; ?>>
                        Publicado
                    </option>

                    <option value="cancelado"
                        <?php echo $estado === "cancelado" ? "selected" : ""; ?>>
                        Cancelado
                    </option>

                    <option value="finalizado"
                        <?php echo $estado === "finalizado" ? "selected" : ""; ?>>
                        Finalizado
                    </option>

                </select>

            </div>

            <div class="acciones-formulario">

                <button type="submit" class="boton">
                    Guardar cambios
                </button>

                <a href="eventos.php" class="boton">
                    Volver
                </a>

            </div>

        </form>

    </div>

</main>

<footer>

    <p>Resistencia Cultura - Panel de administración</p>

</footer>

</body>
</html>
