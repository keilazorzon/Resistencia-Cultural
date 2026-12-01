
<?php
session_start();

// Conexión a la base de datos
require_once __DIR__ . "/../config/conexion.php";

$error = "";

// Procesar inicio de sesión
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $correo = trim($_POST["correo"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";

    if ($correo === "" || $contrasena === "") {

        $error = "Completá todos los campos.";

    } else {

        $sql = "SELECT * FROM usuarios
                WHERE correo = ?
                AND activo = 1
                LIMIT 1";

        $consulta = $conexion->prepare($sql);
        $consulta->execute([$correo]);

        $usuario = $consulta->fetch();

        if ($usuario && password_verify(
            $contrasena,
            $usuario["contrasena"]
        )) {

            // Regenerar identificador de sesión
            session_regenerate_id(true);

            // Guardar datos del usuario
            $_SESSION["id_usuario"] = $usuario["id_usuario"];
            $_SESSION["nombre"] = $usuario["nombre"];
            $_SESSION["apellido"] = $usuario["apellido"];
            $_SESSION["correo"] = $usuario["correo"];
            $_SESSION["rol"] = $usuario["rol"];

            // Por ahora regresamos al inicio
// Redirigir según el rol
if ($usuario["rol"] === "admin") {

    header("Location: ../administracion/index.php");

} elseif ($usuario["rol"] === "organizador") {

    header("Location: ../organizador/index.php");

} else {

    header("Location: ../index.php?login=exitoso");

}

exit;

        } else {

            $error = "Correo electrónico o contraseña incorrectos.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Iniciar sesión - Resistencia Cultura</title>

    <link rel="stylesheet" href="../assets/css/estilos.css">
</head>

<body>

<div class="formulario-acceso">

    <h1>RESISTENCIA CULTURA</h1>

    <h2>Iniciar sesión</h2>

    <p>Ingresá a tu cuenta para reservar tus entradas.</p>

    <?php if (isset($_GET["registro"]) && $_GET["registro"] === "exitoso"): ?>

        <p class="mensaje-exito">
            ¡Tu cuenta fue creada correctamente!
            Ahora podés iniciar sesión.
        </p>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <p class="mensaje-error">
            <?php echo htmlspecialchars($error); ?>
        </p>

    <?php endif; ?>

    <form method="POST" action="login.php">

        <label>Correo electrónico</label>

        <input
            type="email"
            name="correo"
            required
            maxlength="120"
        >

        <label>Contraseña</label>

        <input
            type="password"
            name="contrasena"
            required
        >

        <button type="submit" class="boton-formulario">
            INGRESAR
        </button>

    </form>

    <p>¿Todavía no tenés una cuenta?</p>

    <a href="registro.php">Crear una cuenta</a>

    <br><br>

    <a href="../index.php">Volver al inicio</a>

</div>

</body>
</html>
