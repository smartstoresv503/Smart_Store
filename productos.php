<?php
header('Content-Type: application/json; charset=utf-8');

// ✅ Conexión a base de datos en la nube
$host = "45.77.82.37";
$usuario = "empleados";
$password = "empleados123";
$bd = "smart_store";

$conn = new mysqli($host, $usuario, $password, $bd);
$conn->set_charset("utf8");

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["error" => "Error de conexión a la base de datos: " . $conn->connect_error]);
    exit;
}

// ✅ Ruta de imágenes (servidor local o nube)
$ruta_img = __DIR__ . "/img/productos/";

// ⚠️ Asegúrate que esta URL corresponda al lugar donde están tus imágenes
$url_base = "http://localhost/smart_store/img/productos/";
// Ejemplo si tus imágenes están en la nube:
// $url_base = "http://45.77.82.37/smart_store/img/productos/";

$sql = "SELECT * FROM productos ORDER BY id_producto";

$result = $conn->query($sql);
$productos = [];

if ($result) {
    while ($fila = $result->fetch_assoc()) {
        $id = $fila['id_producto'];

        // Buscar imagen según extensión
        $extensiones = ['jpg', 'png', 'webp', 'jpeg'];
        $img_encontrada = null;

        foreach ($extensiones as $ext) {
            $ruta_archivo = $ruta_img . $id . '.' . $ext;
            if (file_exists($ruta_archivo)) {
                $img_encontrada = $url_base . $id . '.' . $ext;
                break;
            }
        }

        if (!$img_encontrada) {
            $img_encontrada = $url_base . "sin_imagen.png";
        }

        $fila['img'] = $img_encontrada;

        // Formatear precios y otros campos numéricos
        $fila['precio_compra'] = number_format((float)($fila['precio_compra'] ?? 0), 2, '.', '');
        $fila['precio_venta'] = number_format((float)($fila['precio_venta'] ?? 0), 2, '.', '');
        $fila['ganancia'] = number_format((float)($fila['ganancia'] ?? 0), 2, '.', '');
        $fila['iva'] = number_format((float)($fila['iva'] ?? 0), 2, '.', '');
        $fila['stock'] = (int)($fila['stock'] ?? 0);
        $fila['stock_mini'] = (int)($fila['stock_mini'] ?? 0);

        // Asegurar que campos opcionales no sean nulos
        $fila['marca'] = $fila['marca'] ?? '';
        $fila['descripcion'] = $fila['descripcion'] ?? '';
        $fila['codigo_barra'] = $fila['codigo_barra'] ?? '';

        $productos[] = $fila;
    }

    echo json_encode($productos, JSON_UNESCAPED_UNICODE);
} else {
    http_response_code(500);
    echo json_encode(["error" => "Error en la consulta"]);
}

$conn->close();
