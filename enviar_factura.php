<?php
// Evitar salida HTML
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__.'/php_errors.log');

require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/fpdf.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Encabezados
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// Capturar errores fatales y excepciones
set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
set_exception_handler(function($e){
    http_response_code(500);
    echo json_encode([
        "status"=>"error",
        "msg"=>"Excepción no capturada: ".$e->getMessage(),
        "modal"=>false
    ]);
    exit();
});
register_shutdown_function(function() {
    $err = error_get_last();
    if ($err) {
        echo json_encode([
            "status"=>"error",
            "msg"=>"Error fatal: ".$err['message'],
            "modal"=>false
        ]);
        exit();
    }
});

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$response = ["status"=>"error","msg"=>"Error inesperado","modal"=>false];
$conn = null;

try {
    date_default_timezone_set('America/El_Salvador');

    $conn = new mysqli("45.77.82.37","empleados","empleados123","smart_store");
    $conn->set_charset("utf8mb4");
    $conn->begin_transaction();

    // ===== Entradas =====
    $nombre       = trim($_POST['nombre'] ?? '');
    $apellido     = trim($_POST['apellido'] ?? '');
    $correo       = trim($_POST['correo'] ?? '');
    $direccion    = trim($_POST['direccion'] ?? '');
    $carrito_json = $_POST['carrito'] ?? '';
    $dui          = trim($_POST['dui'] ?? '');
    $tipo_tarjeta = trim($_POST['tipo_tarjeta'] ?? '');
    $tipo_doc     = strtolower(trim($_POST['tipo_doc'] ?? 'factura'));

    if(!$nombre || !$apellido || !$correo || !$direccion || !$carrito_json) {
        throw new Exception("Faltan datos obligatorios.");
    }
    if(!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        throw new Exception("Correo inválido.");
    }

    $carrito = json_decode($carrito_json,true);
    if(!is_array($carrito) || empty($carrito)) {
        throw new Exception("Carrito inválido.");
    }

    // ===== Insertar cliente =====
    $stmtCliente = $conn->prepare("INSERT INTO clientes (Nombre, Apellido, Correo, Dui) VALUES (?,?,?,?)");
    $stmtCliente->bind_param("ssss",$nombre,$apellido,$correo,$dui);
    $stmtCliente->execute();
    $id_cliente = $stmtCliente->insert_id;
    $stmtCliente->close();

    // ===== Procesar carrito =====
    $stmtGetProd = $conn->prepare("SELECT nombre_prod, iva, codigo_barra, stock FROM productos WHERE id_producto=? FOR UPDATE");
    $total_con_iva=0; $items=[];

    foreach($carrito as $item){
        $id_producto=(int)($item['id_producto'] ?? ($item['id'] ?? 0));
        $cantidad=(int)($item['cantidad'] ?? 0);
        $precio_unit=(float)($item['precio'] ?? 0);
        if($id_producto<=0 || $cantidad<=0 || $precio_unit<=0) throw new Exception("Producto inválido en carrito.");

        $stmtGetProd->bind_param("i",$id_producto);
        $stmtGetProd->execute();
        $res=$stmtGetProd->get_result();
        $prod=$res->fetch_assoc();
        if(!$prod) throw new Exception("El producto $id_producto no existe.");
        if($prod['stock']<$cantidad) throw new Exception("Stock insuficiente para {$prod['nombre_prod']}");

        $subtotal=$cantidad*$precio_unit;
        $total_con_iva+=$subtotal;

        $items[]= [
            "id_producto"=>$id_producto,
            "ref"=>$prod['codigo_barra'] ?: $id_producto,
            "nombre"=>$item['nombre'] ?? $prod['nombre_prod'],
            "cantidad"=>$cantidad,
            "pu"=>$precio_unit,
            "subtotal"=>$subtotal
        ];
    }
    $stmtGetProd->close();

    // IVA = Total - (Total / 1.13)
    $subtotal_real = round($total_con_iva/1.13,2);
    $iva_monto = round($total_con_iva - $subtotal_real,2);

    // ===== Insertar venta =====
    $stmtVenta = $conn->prepare("INSERT INTO ventas (id_turno,metodo_pago,total,fecha_venta) VALUES (?,?,?,?)");
    $id_turno=1; $metodo_pago=$tipo_tarjeta ?: "No especificado"; $fecha_venta=date("Y-m-d H:i:s");
    $stmtVenta->bind_param("isds",$id_turno,$metodo_pago,$total_con_iva,$fecha_venta);
    $stmtVenta->execute();
    $id_venta=$stmtVenta->insert_id;
    $stmtVenta->close();

    // ===== Guardar datos en facturas_fcf (sin Nit/Nrc) =====
    $stmtFac = $conn->prepare("INSERT INTO facturas_fcf (Direccion, ID_Empleado) VALUES (?,?)");
    $id_empleado = 1;
    $stmtFac->bind_param("si",$direccion,$id_empleado);
    $stmtFac->execute();
    $stmtFac->close();

    // ===== Detalle y stock =====
    $stmtDet=$conn->prepare("INSERT INTO detalle_ventas (Cantidad,Precio_unitario,Subtotal,ID_Venta,ID_Producto) VALUES (?,?,?,?,?)");
    $stmtStock=$conn->prepare("UPDATE productos SET stock=stock-? WHERE id_producto=?");
    foreach($items as $row){
        $stmtDet->bind_param("iddii",$row['cantidad'],$row['pu'],$row['subtotal'],$id_venta,$row['id_producto']);
        $stmtDet->execute();
        $stmtStock->bind_param("ii",$row['cantidad'],$row['id_producto']);
        $stmtStock->execute();
    }
    $stmtDet->close(); $stmtStock->close();

    // ===== Dirección venta =====
    $stmtLinea=$conn->prepare("INSERT INTO ventas_linea (Direccion,Fecha_env,Nombre,ID_Venta) VALUES (?,?,?,?)");
    $fecha_env=date("Y-m-d"); $nombre_completo="$nombre $apellido";
    $stmtLinea->bind_param("sssi",$direccion,$fecha_env,$nombre_completo,$id_venta);
    $stmtLinea->execute(); $stmtLinea->close();

    $conn->commit();

    $response=["status"=>"ok","msg"=>"Factura generada correctamente.","modal"=>true];

    // ===== Generar PDF =====
    class PDF extends FPDF {
        function Header(){
            $logo_path = __DIR__.'/img/logo.png';
            if(file_exists($logo_path)) {
                $this->Image($logo_path,10,8,30); // logo un poco más grande
            }
            $this->SetFont('Arial','B',26); // título más grande
            $this->Cell(0,20, mb_convert_encoding("FACTURA (DEMO)",'ISO-8859-1','UTF-8'),0,1,'C');
            $this->Ln(5);
        }
        function Footer(){
            global $nombre, $apellido, $metodo_pago, $tipo_tarjeta, $direccion;

            $this->SetY(-75);
            $this->SetFont('Arial','B',11);

            // Sección contacto - izquierda
            $this->SetX(10);
            $this->MultiCell(90,7,
                mb_convert_encoding("Contacto:\nTel: 503 2222 3333\nEmail: smartstoresv503@gmail.com\nDirección: San Salvador, El Salvador",'ISO-8859-1','UTF-8')
            );

            // Sección información de pago y cliente - derecha
            $this->SetXY(110,-75);
            $this->MultiCell(90,7,
                mb_convert_encoding("Información de pago\nCliente: $nombre $apellido\nMétodo de pago: $metodo_pago\nFecha de emisión: ".date("d/m/Y h:i:s A"),'ISO-8859-1','UTF-8')
            );

            // Mensaje pequeño al final de la página
            $this->SetY(-10);
            $this->SetFont('Arial','I',8);
            $this->Cell(0,5, mb_convert_encoding("Factura electrónica Smart Store",'ISO-8859-1','UTF-8'),0,0,'C');
        }
    }

    $pdf = new PDF();
    $pdf->AddPage();
    $pdf->SetFont('Arial','',10);

    // Todos los datos alineados a la derecha en el orden solicitado
    $pdf->Cell(0,6, mb_convert_encoding("Factura N°: ".str_pad($id_venta,5,'0',STR_PAD_LEFT),'ISO-8859-1','UTF-8'),0,1,'R');
    $pdf->Cell(0,6, mb_convert_encoding("Cliente: $nombre $apellido",'ISO-8859-1','UTF-8'),0,1,'R');
    $pdf->Cell(0,6, mb_convert_encoding("DUI: $dui",'ISO-8859-1','UTF-8'),0,1,'R');
    $pdf->Cell(0,6, mb_convert_encoding("Dirección: $direccion",'ISO-8859-1','UTF-8'),0,1,'R');
    $pdf->Cell(0,6, mb_convert_encoding("Correo: $correo",'ISO-8859-1','UTF-8'),0,1,'R');
    $pdf->Cell(0,6, mb_convert_encoding("Fecha: ".date("d/m/Y h:i:s A"),'ISO-8859-1','UTF-8'),0,1,'R');

    $pdf->Ln(5);

    // Tabla productos
    $pdf->SetFillColor(0,0,0);
    $pdf->SetTextColor(255,255,255);
    $pdf->SetFont('Arial','B',10);
    $pdf->Cell(80,8, mb_convert_encoding("Descripción",'ISO-8859-1','UTF-8'),1,0,'C',true);
    $pdf->Cell(30,8, mb_convert_encoding("Cantidad",'ISO-8859-1','UTF-8'),1,0,'C',true);
    $pdf->Cell(40,8, mb_convert_encoding("Precio",'ISO-8859-1','UTF-8'),1,0,'C',true);
    $pdf->Cell(40,8, mb_convert_encoding("Total",'ISO-8859-1','UTF-8'),1,1,'C',true);

    $pdf->SetFont('Arial','',10);
    $pdf->SetTextColor(0,0,0);

    $row_height = 8;
    foreach($items as $it){
        $pdf->Cell(80,$row_height, mb_convert_encoding($it['nombre'],'ISO-8859-1','UTF-8'),1);
        $pdf->Cell(30,$row_height,$it['cantidad'],1,0,'C');
        $pdf->Cell(40,$row_height,"$".number_format($it['pu'],2),1,0,'R');
        $pdf->Cell(40,$row_height,"$".number_format($it['subtotal'],2),1,1,'R');
    }

    $pdf->Cell(150,$row_height, mb_convert_encoding("Subtotal",'ISO-8859-1','UTF-8'),1,0,'R');
    $pdf->Cell(40,$row_height,"$".number_format($subtotal_real,2),1,1,'R');
    $pdf->Cell(150,$row_height, mb_convert_encoding("Impuestos (IVA 13%)",'ISO-8859-1','UTF-8'),1,0,'R');
    $pdf->Cell(40,$row_height,"$".number_format($iva_monto,2),1,1,'R');
    $pdf->SetFont('Arial','B',11);
    $pdf->Cell(150,$row_height, mb_convert_encoding("TOTAL",'ISO-8859-1','UTF-8'),1,0,'R');
    $pdf->Cell(40,$row_height,"$".number_format($total_con_iva,2),1,1,'R');

    $nombre_pdf = __DIR__."/factura_$id_venta.pdf";
    $pdf->Output("F", $nombre_pdf);

    // ===== Enviar correo =====
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host='smtp.gmail.com';
        $mail->SMTPAuth=true;
        $mail->Username='smartstoresv503@gmail.com';
        $mail->Password='ctlypyxzxqsjgfjr';
        $mail->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port=587;
        $mail->CharSet='UTF-8';
        $mail->setFrom('smartstoresv503@gmail.com','Smart Store');
        $mail->addAddress($correo,"$nombre $apellido");
        $mail->Subject="Factura Smart Store";
        $mail->Body="Hola $nombre,\n\nAdjuntamos tu $tipo_doc de compra.\n\nSmart Store El Salvador.";
        $mail->addAttachment($nombre_pdf);
        $mail->send();
    } catch(Exception $em){
        $response['mail_warning']="⚠️ No se pudo enviar el documento por correo, pero tu compra fue registrada.";
    } finally {
        if(file_exists($nombre_pdf)) unlink($nombre_pdf);
    }

}catch(Exception $e){
    if($conn) $conn->rollback();
    $response=["status"=>"error","msg"=>"Error: ".$e->getMessage(),"modal"=>false];
}finally{
    if($conn) $conn->close();
}

echo json_encode($response);
exit();
