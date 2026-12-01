
<?php

session_start();

// Eliminar todas las variables de sesión
$_SESSION = [];

// Destruir la sesión
session_destroy();

// Volver a la página principal
header("Location: ../index.php?logout=exitoso");
exit;

?>
