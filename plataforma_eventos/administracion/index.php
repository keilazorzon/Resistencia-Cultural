
<?php

session_start();

require_once "../config/conexion.php";

// Verificar que haya iniciado sesión
if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../autenticacion/login.php");
    exit;
}

// Verificar que sea administrador
if ($_SESSION["rol"] !== "admin") {
    header("Location: ../index.php?acceso=denegado");
    exit;
}

// Obtener cantidad de eventos
$sql = "SELECT COUNT(*) FROM eventos";
$total_eventos = $conexion->query($sql)->fetchColumn();

// Obtener cantidad de usuarios
$sql = "SELECT COUNT(*) FROM usuarios";
$total_usuarios = $conexion->query($sql)->fetchColumn();

// Obtener cantidad de reservas
$sql = "SELECT COUNT(*) FROM reservas
        WHERE estado = 'confirmada'";
$total_reservas = $conexion->query($sql)->fetchColumn();

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Administración - Resistencia Cultura</title>

    <link rel="stylesheet" href="../assets/css/estilos.css">
</head>

<body>

<div class="franja"></div>

<header class="navbar">

    <div class="logos">
        <h2>RESISTENCIA <span>CULTURA</span></h2>
        <div class="municipalidad">
            Municipalidad de<br>
            <strong>Resistencia</strong>
        </div>
    </div>

    <div class="menu">
        <a href="../index.php">Ver página web</a>
        <a href="../autenticacion/logout.php">Cerrar sesión</a>
    </div>

</header>

<main>

    <section class="seccion">

        <h1>Panel de administración</h1>

        <p>
            Bienvenido/a,
            <?php echo htmlspecialchars($_SESSION["nombre"]); ?>.
        </p>

        <p>Desde aquí podrás gestionar Resistencia Cultura.</p>

        <div class="eventos-grid">

            <div class="reserva-caja">
                <h3>Eventos</h3>
                <h2><?php echo $total_eventos; ?></h2>
                <p>Eventos registrados</p>
                <a href="eventos.php" class="boton">
                    Gestionar eventos
                </a>
            </div>

            <div class="reserva-caja">
                <h3>Usuarios</h3>
                <h2><?php echo $total_usuarios; ?></h2>
                <p>Usuarios registrados</p>
            </div>

            <div class="reserva-caja">
                <h3>Reservas</h3>
                <h2><?php echo $total_reservas; ?></h2>
                <p>Reservas confirmadas</p>
            </div>

        </div>

    </section>

</main>

<footer>
    <p>Resistencia Cultura - Panel administrativo</p>
</footer>

</body>
</html>
