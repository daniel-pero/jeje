
<?php

require_once "conexion.php";

echo "¡Conexión exitosa con la base de datos!";

// Consultar los cortes registrados
$sql = "SELECT id_corte, nombre, precio FROM cortes";
$resultado = $conexion->query($sql);

echo "<h2>Cortes registrados</h2>";

if ($resultado && $resultado->num_rows > 0) {

    while ($corte = $resultado->fetch_assoc()) {

        echo "<p>";
        echo $corte["id_corte"] . " - ";
        echo $corte["nombre"] . " - $";
        echo $corte["precio"];
        echo "</p>";

    }

} else {
    echo "No hay cortes registrados.";
}

$conexion->close();

?>
