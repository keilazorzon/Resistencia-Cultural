
<?php
session_start();
require_once "../config/conexion.php";

$error = "";
$exito = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre = trim($_POST["nombre"] ?? "");
    $apellido = trim($_POST["apellido"] ?? "");
    $correo = trim($_POST["correo"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";
    $confirmar = $_POST["confirmar"] ?? "";

    if (
        $nombre === "" ||
        $apellido === "" ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
        strlen($contrasena) < 8
    ) {
        $error = "Completá todos los campos correctamente. La contraseña debe tener al menos 8 caracteres.";

    } elseif ($contrasena !== $confirmar) {

        $error = "Las contraseñas no coinciden.";

    } else {

        try {

            $hash = password_hash($contrasena, PASSWORD_DEFAULT);

            $sql = "INSERT INTO usuarios
                    (nombre, apellido, correo, contrasena, rol)
                    VALUES (?, ?, ?, ?, 'asistente')";

            $consulta = $conexion->prepare($sql);


$consulta->execute([
    $nombre,
    $apellido,
    $correo,
    $hash
]);

// Obtener el ID del usuario recién creado
$id_usuario = $conexion->lastInsertId();

// Crear la sesión automáticamente
session_regenerate_id(true);

$_SESSION["id_usuario"] = $id_usuario;
$_SESSION["nombre"] = $nombre;
$_SESSION["apellido"] = $apellido;
$_SESSION["correo"] = $correo;
$_SESSION["rol"] = "asistente";

// Redirigir a la página principal
header("Location: ../index.php?registro=exitoso");
exit;

        } catch (PDOException $e) {

            if ($e->getCode() == "23000") {
                $error = "Este correo electrónico ya está registrado.";
            } else {
                $error = "Ocurrió un error al crear la cuenta.";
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
    <title>Crear cuenta - Resistencia Cultura</title>
    <link rel="stylesheet" href="../assets/css/estilos.css">
</head>

<body>

<div class="formulario-acceso">

    <h1>RESISTENCIA CULTURA</h1>
    <h2>Crear una cuenta</h2>

    <p>Registrate para reservar tus entradas gratuitas.</p>

    <?php if ($error): ?>
        <p class="mensaje-error">
            <?php echo htmlspecialchars($error); ?>
        </p>
    <?php endif; ?>

    <?php if ($exito): ?>
        <p class="mensaje-exito">
            <?php echo htmlspecialchars($exito); ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <label>Nombre</label>
        <input type="text" name="nombre" required maxlength="60">

        <label>Apellido</label>
        <input type="text" name="apellido" required maxlength="60">

        <label>Correo electrónico</label>
        <input type="email" name="correo" required maxlength="120">

        <label>Contraseña</label>
        <input type="password" name="contrasena" required minlength="8">

        <label>Confirmar contraseña</label>
        <input type="password" name="confirmar" required minlength="8">

        <button type="submit" class="boton-formulario">
            CREAR CUENTA
        </button>

    </form>

    <p>¿Ya tenés una cuenta?</p>

    <a href="login.php">Iniciar sesión</a>

    <br><br>

    <a href="../index.php">Volver al inicio</a>

</div>

</body>
</html>
