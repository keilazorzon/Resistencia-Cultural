
<?php
session_start();

require_once "../config/conexion.php";

// Comprobar sesión
if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../autenticacion/login.php");
    exit;
}

// Comprobar permisos
if (!isset($_SESSION["rol"]) || $_SESSION["rol"] !== "admin") {
    header("Location: ../index.php?acceso=denegado");
    exit;
}

// Token CSRF
if (empty($_SESSION["token_eventos"])) {
    $_SESSION["token_eventos"] = bin2hex(random_bytes(32));
}

$errores = [];
$titulo = "";
$descripcion = "";
$categoria = "";
$fecha = "";
$hora = "";
$ubicacion = "";
$cupo_maximo = "";
$estado = "publicado";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validar token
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
    $estado = $_POST["estado"] ?? "publicado";

    // Validaciones
    if ($titulo === "") {
        $errores[] = "El título es obligatorio.";
    }

    if ($descripcion === "") {
        $errores[] = "La descripción es obligatoria.";
    }

    if ($categoria === "") {
        $errores[] = "Seleccioná una categoría.";
    }

    $fechaValida = DateTime::createFromFormat("!Y-m-d", $fecha);

    if (!$fechaValida || $fechaValida->format("Y-m-d") !== $fecha) {
        $errores[] = "Ingresá una fecha válida.";
    }

    $horaValida = DateTime::createFromFormat("!H:i", $hora);

    if (!$horaValida || $horaValida->format("H:i") !== $hora) {
        $errores[] = "Ingresá una hora válida.";
    }

    if ($ubicacion === "") {
        $errores[] = "La ubicación es obligatoria.";
    }

    if ($cupo_maximo === false || $cupo_maximo <= 0) {
        $errores[] = "El cupo máximo debe ser un número mayor a cero.";
    }

    if (!in_array($estado, ["publicado", "cancelado", "finalizado"], true)) {
        $errores[] = "El estado seleccionado no es válido.";
    }

    // Preparar imagen
    $nombreImagen = null;
    $rutaDestino = null;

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

                if (!is_dir($carpetaDestino)) {
                    $errores[] = "No existe la carpeta uploads/eventos.";
                } else {
                    $rutaDestino = $carpetaDestino . $nombreImagen;
                }
            }
        }
    }

    // Guardar evento
    if (empty($errores)) {

        try {

            // IMPORTANTE:
            // La columna actual se llama id_organizador.
            // Temporalmente guardamos allí el ID del administrador creador.
            $id_creador = $_SESSION["id_usuario"];

            $sql = "INSERT INTO eventos
                    (
                        titulo,
                        descripcion,
                        categoria,
                        fecha,
                        hora,
                        ubicacion,
                        cupo_maximo,
                        cupos_disponibles,
                        imagen,
                        estado,
                        id_organizador
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $consulta = $conexion->prepare($sql);

            // Mover imagen y registrar evento
            $conexion->beginTransaction();

            if ($nombreImagen !== null) {
                if (!move_uploaded_file($archivoTemporal, $rutaDestino)) {
                    throw new Exception("No se pudo guardar la imagen.");
                }
            }

            $consulta->execute([
                $titulo,
                $descripcion,
                $categoria,
                $fecha,
                $hora,
                $ubicacion,
                $cupo_maximo,
                $cupo_maximo,
                $nombreImagen,
                $estado,
                $id_creador
            ]);

            $conexion->commit();

            header("Location: eventos.php?mensaje=creado");
            exit;

        } catch (Throwable $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            if ($nombreImagen !== null && isset($rutaDestino)
                && file_exists($rutaDestino)) {
                unlink($rutaDestino);
            }

            $errores[] = "No se pudo crear el evento. Revisá la configuración de la base de datos.";
        }
    }
}

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Crear evento | Resistencia Cultura</title>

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

        .formulario-evento .errores {
            background: #ffe5e5;
            color: #a00000;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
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

        <h1>Crear nuevo evento</h1>

        <p>Completá los datos para incorporar una actividad cultural.</p>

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

        <form method="POST" enctype="multipart/form-data">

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

                    <?php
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
                    ?>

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
                    placeholder="Ej: Centro Cultural Nordeste"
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
            </div>

            <div class="campo">
                <label for="imagen">Imagen del evento</label>

                <input
                    type="file"
                    id="imagen"
                    name="imagen"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >

                <small>Formatos permitidos: JPG, PNG y WEBP. Máximo 5 MB.</small>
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
                    Guardar evento
                </button>

                <a href="eventos.php" class="boton">
                    Cancelar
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
