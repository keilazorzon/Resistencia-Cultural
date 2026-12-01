<?php
session_start();

require_once "config/conexion.php";

// Obtener los eventos publicados
$sql = "SELECT * FROM eventos
        WHERE estado = 'publicado'
        AND fecha >= CURDATE()
        ORDER BY fecha ASC, hora ASC";

$consulta = $conexion->prepare($sql);
$consulta->execute();

$eventos = $consulta->fetchAll();
?>



<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resistencia Cultura</title>
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>

<body>

<header>
    <div class="franja"></div>

    <nav class="navbar">

        <div class="logos">
            <h2>RESISTENCIA <span>CULTURA</span></h2>
            <div class="municipalidad">
                Municipalidad de<br>
                <strong>Resistencia</strong>
            </div>
        </div>


<div class="menu">

    <a href="#inicio">Inicio</a>
    <a href="#eventos">Qué hacer</a>
    <a href="#reservar">Reservar</a>
    <a href="#calendario">Calendario</a>
    <a href="#contacto">Contáctanos</a>

    <?php if (isset($_SESSION["id_usuario"])): ?>

        <span>
            Hola, <?php echo htmlspecialchars($_SESSION["nombre"]); ?>
        </span>

        <a href="autenticacion/logout.php">Cerrar sesión</a>

    <?php else: ?>

        <a href="autenticacion/login.php">Ingresar</a>

    <?php endif; ?>

</div>

    </nav>
</header>

<main>

    <!-- INICIO -->
    <section id="inicio" class="inicio">

        <div class="bienal-titulo">
            <p>Próximamente</p>
            <h1>BIENAL 2028</h1>
        </div>

        <div class="bienal-contenido">
            <div class="imagen-bienal">
                <img src="assets/img/bienal.jpg" alt="Bienal de Resistencia">
            </div>

            <div class="descripcion">
                <p>
                    ¡Se reinicia la cuenta regresiva para la Bienal!
                    Faltan 2 años para volver a vivir una experiencia única,
                    donde el arte, la cultura y la creatividad serán protagonistas.
                    Se aproxima una nueva edición llena de talento,
                    emoción y encuentros que nos harán vibrar.
                </p>
            </div>
        </div>

    </section>

    <!-- EVENTOS -->

<!-- EVENTOS -->
<section id="eventos" class="seccion">

    <h2>ESTA SEMANA</h2>

    <div class="eventos-grid">

        <?php if (count($eventos) > 0): ?>

            <?php foreach ($eventos as $evento): ?>

                <article class="evento">

                    <?php if (!empty($evento['imagen'])): ?>
                        <img
                            src="assets/img/<?php echo htmlspecialchars($evento['imagen']); ?>"
                            alt="<?php echo htmlspecialchars($evento['titulo']); ?>"
                        >
                    <?php else: ?>
                        <div class="imagen-vacia">
                            EVENTO CULTURAL
                        </div>
                    <?php endif; ?>

                    <div class="evento-info">

                        <span class="categoria">
                            <?php echo htmlspecialchars($evento['categoria'] ?? 'Cultura'); ?>
                        </span>

                        <h3>
                            <?php echo htmlspecialchars($evento['titulo']); ?>
                        </h3>

                        <p>
                            <?php echo htmlspecialchars($evento['descripcion'] ?? ''); ?>
                        </p>

                        <p>
                            <strong>FECHA:</strong>
                            <?php echo date('d/m/Y', strtotime($evento['fecha'])); ?>
                        </p>

                        <p>
                            <strong>HORA:</strong>
                            <?php echo substr($evento['hora'], 0, 5); ?>
                        </p>

                        <p>
                            <strong>LUGAR:</strong>
                            <?php echo htmlspecialchars($evento['ubicacion']); ?>
                        </p>

                        <strong class="entrada">
                            ENTRADA GRATUITA
                        </strong>

                        <?php if ($evento['cupos_disponibles'] > 0): ?>

                            <p class="disponibilidad">
                                <?php echo $evento['cupos_disponibles']; ?>
                                lugares disponibles
                            </p>

                           
<?php if (isset($_SESSION["id_usuario"])): ?>

    <a href="#reservar" class="boton">
        Continuar con la reserva
    </a>

<?php else: ?>


<?php if (isset($_SESSION["id_usuario"])): ?>

    <p>
        ¡Hola, <?php echo htmlspecialchars($_SESSION["nombre"]); ?>!
    </p>

    <p>Ya podés acceder al sistema de reservas.</p>

    <a href="#eventos" class="boton">
        ELEGIR UN EVENTO
    </a>

<?php else: ?>

    <a href="autenticacion/login.php" class="boton">
        Iniciar sesión para reservar
    </a>

<?php endif; ?>

<?php endif; ?>

                        <?php else: ?>

                            <p class="agotado">CUPOS AGOTADOS</p>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="sin-eventos">
                <h3>¡Próximamente!</h3>
                <p>
                    Estamos preparando nuevas propuestas culturales.
                    Muy pronto encontrarás aquí nuestros próximos eventos.
                </p>
            </div>

        <?php endif; ?>

    </div>

</section>

   
<section id="reservar" class="seccion">

    <h2>RESERVÁ TUS ENTRADAS</h2>

    <div class="reserva-contenido">

        <div>
            <h3>Próximos eventos</h3>
            <p>Elegí un evento y reservá tu lugar.</p>
        </div>

        <div class="reserva-caja">

            <h3>Reservar ahora</h3>
            <p>Seleccioná la cantidad de entradas.</p>
            <p>MÁXIMO 5</p>

            <?php if (isset($_SESSION["id_usuario"])): ?>

                <p>
                    ¡Hola,
                    <?php echo htmlspecialchars($_SESSION["nombre"]); ?>!
                </p>

                <a href="#eventos" class="boton">
                    ELEGIR UN EVENTO
                </a>

            <?php else: ?>

                <a href="autenticacion/login.php" class="boton">
                    Iniciar sesión para reservar
                </a>

            <?php endif; ?>

        </div>

    </div>

</section>


    <!-- CALENDARIO -->
    <section id="calendario" class="seccion">

        <h2>CALENDARIO CULTURAL</h2>

        <div class="calendario">
            <h3>PRÓXIMOS EVENTOS</h3>
            <p>Consultá las fechas de nuestras actividades culturales.</p>
            <div id="calendario-eventos">
                Próximamente podrás consultar aquí los eventos.
            </div>
        </div>

    </section>

    <!-- CONTACTO -->
    <section id="contacto" class="seccion contacto">

        <h2>¡CONTACTANOS!</h2>

        <p>
            Este es un espacio para que acerques comentarios,
            dudas o sugerencias.
        </p>

        <div class="datos-contacto">
            <p>TELÉFONO: +54 9 362 529 0921</p>
            <p>CORREO: RESISTENCIACULTURAL@GMAIL.COM</p>
        </div>

    </section>

</main>

<footer>
    <p>Resistencia Cultura - Plataforma de Eventos Culturales</p>
</footer>

</body>