
<?php
session_start();

require_once "../config/conexion.php";

// Verificar que el usuario haya iniciado sesión
if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../autenticacion/login.php");
    exit;
}

// Verificar que sea administrador
if (!isset($_SESSION["rol"]) || $_SESSION["rol"] !== "admin") {
    header("Location: ../index.php?acceso=denegado");
    exit;
}

// Token de seguridad para los formularios
if (empty($_SESSION["token_eventos"])) {
    $_SESSION["token_eventos"] = bin2hex(random_bytes(32));
}

// Cancelar un evento
if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["cancelar_evento"])) {

    if (
        !isset($_POST["token"])
        || !hash_equals($_SESSION["token_eventos"], $_POST["token"])
    ) {
        die("Solicitud no válida.");
    }

    $id_evento = filter_input(INPUT_POST, "id_evento", FILTER_VALIDATE_INT);

    if ($id_evento) {
        $sql = "UPDATE eventos
                SET estado = 'cancelado'
                WHERE id_evento = ?
                AND estado = 'publicado'";

        $consulta = $conexion->prepare($sql);
        $consulta->execute([$id_evento]);
    }

    header("Location: eventos.php?mensaje=cancelado");
    exit;
}

// Obtener todos los eventos
$sql = "SELECT * FROM eventos
        ORDER BY fecha DESC, hora DESC";

$consulta = $conexion->prepare($sql);
$consulta->execute();

$eventos = $consulta->fetchAll(PDO::FETCH_ASSOC);

// Función para mostrar texto de forma segura
function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Administrar eventos | Resistencia Cultura</title>

    <link rel="stylesheet" href="../assets/css/estilos.css">
</head>

<body>

<header>
    <nav class="navbar">
        <div class="logos">
            <h2>RESISTENCIA <span>CULTURA</span></h2>
        </div>

        <div class="menu">
            <a href="index.php">Panel principal</a>
            <a href="../index.php">Ver página pública</a>
            <a href="../autenticacion/logout.php">Cerrar sesión</a>
        </div>
    </nav>
</header>

<main class="seccion">

    <h1>Administración de eventos</h1>

    <p>
        Desde aquí podrás consultar y gestionar los eventos culturales
        de Resistencia Cultura.
    </p>

    <a href="crear_evento.php" class="boton">
        + Crear nuevo evento
    </a>

    <?php if (isset($_GET["mensaje"]) && $_GET["mensaje"] === "cancelado"): ?>
        <p>El evento fue cancelado correctamente.</p>
    <?php endif; ?>

    <div class="eventos-grid">

        <?php if (count($eventos) > 0): ?>

            <?php foreach ($eventos as $evento): ?>

                <article class="evento">

                    <?php if (!empty($evento["imagen"])): ?>
                        <img
src="../uploads/eventos/<?php echo escapar(basename($evento["imagen"])); ?>"                            alt="<?php echo escapar($evento["titulo"]); ?>"
                        >
                    <?php else: ?>
                        <div class="imagen-vacia">
                            SIN IMAGEN
                        </div>
                    <?php endif; ?>

                    <div class="evento-info">

                        <span class="categoria">
                            <?php echo escapar($evento["categoria"] ?? "Cultura"); ?>
                        </span>

                        <h3>
                            <?php echo escapar($evento["titulo"]); ?>
                        </h3>

                        <p>
                            <?php echo escapar($evento["descripcion"]); ?>
                        </p>

                        <p>
                            <strong>Fecha:</strong>
                            <?php echo date("d/m/Y", strtotime($evento["fecha"])); ?>
                        </p>

                        <p>
                            <strong>Hora:</strong>
                            <?php echo substr($evento["hora"], 0, 5); ?>
                        </p>

                        <p>
                            <strong>Ubicación:</strong>
                            <?php echo escapar($evento["ubicacion"]); ?>
                        </p>

                        <p>
                            <strong>Cupo máximo:</strong>
                            <?php echo escapar($evento["cupo_maximo"]); ?>
                        </p>

                        <p>
                            <strong>Cupos disponibles:</strong>
                            <?php echo escapar($evento["cupos_disponibles"]); ?>
                        </p>

                        <p>
                            <strong>Estado:</strong>
                            <?php echo ucfirst(escapar($evento["estado"])); ?>
                        </p>

                        <div class="acciones-evento">

<a href="editar_evento.php?id_evento=<?php echo $evento['id_evento']; ?>"
   class="boton">
    Editar
</a>

                            <?php if ($evento["estado"] === "publicado"): ?>

                                <form method="POST"
                                      onsubmit="return confirm('¿Estás seguro de que querés cancelar este evento?');">

                                    <input
                                        type="hidden"
                                        name="id_evento"
                                        value="<?php echo (int)$evento["id_evento"]; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="token"
                                        value="<?php echo escapar($_SESSION["token_eventos"]); ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="cancelar_evento"
                                        class="boton"
                                    >
                                        Cancelar evento
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="sin-eventos">
                <h3>Todavía no hay eventos registrados.</h3>
                <p>Podés comenzar creando el primer evento.</p>
            </div>

        <?php endif; ?>

    </div>

</main>

<footer>
    <p>Resistencia Cultura - Panel de administración</p>
</footer>

</body>
</html>
