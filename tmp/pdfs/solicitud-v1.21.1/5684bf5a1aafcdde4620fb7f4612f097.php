<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?php echo e(preg_replace('/\.pdf$/i', '', $nombre_archivo)); ?></title>
<style>
@page { margin: 10mm 10mm 15mm; }
body { font-family: Helvetica, sans-serif; font-size: 9pt; color: #000; }
table { border-collapse: collapse; width: 190mm; table-layout: fixed; }
td { vertical-align: top; }
tr { page-break-inside: avoid; }
.encabezado td { padding: 0; }
.contacto { width: 100mm; text-align: right; line-height: 4.5mm; }
.contacto p { margin: 0 0 1mm; }
.numero { text-align: right; font-size: 18pt; font-weight: bold; margin: 10mm 0 5mm; }
h1 { font-size: 12pt; text-align: center; text-decoration: underline; margin: 0 0 7mm; }
h2 { font-size: 10.5pt; page-break-after: avoid; }
.cliente td { border: 0.3mm solid #000; padding: 2mm; }
.cliente p { margin: 3mm 0; }
.campos { table-layout: auto; width: 186mm; margin-left: 4mm; margin-bottom: 10mm; }
.campos td { padding-bottom: 2mm; font-size: 10pt; }
.label { width: 54mm; font-weight: bold; }
.sep { width: 4mm; }
.valor { width: 128mm; word-wrap: break-word; }
h3 { font-size: 11pt; border-bottom: 0.2mm solid #aaa; margin-left: 4mm; page-break-after: avoid; }
</style>
</head>
<body>
<table class="encabezado"><tr>
<td style="width:90mm">
<?php if(!empty($logoBase64)): ?>
<img src="<?php echo e($logoBase64); ?>" style="width:<?php echo e($logoAnchoMm); ?>mm;height:<?php echo e($logoAltoMm); ?>mm" alt="CMA">
<?php endif; ?>
</td>
<td class="contacto">
<p><?php echo e(config('certificacion_pdf.direccion')); ?></p>
<p><?php echo e(config('certificacion_pdf.correo')); ?></p>
<p><?php echo e(config('certificacion_pdf.ruc')); ?></p>
</td></tr></table>
<div class="numero">Solicitud N° <?php echo e($numero_solicitud); ?></div>
<h1><?php echo e(config('certificacion_pdf.titulo')); ?></h1>
<h2>Fecha de Emisión del Solicitante: <?php echo e($fecha); ?></h2>
<table class="cliente">
<tr><td><b>DATOS DEL CLIENTE</b></td></tr>
<tr><td>
<p><b>SOLICITANTE: <?php echo e($general['razonSocial']); ?></b></p>
<p><b>RUC: <?php echo e($general['numeroDocumento']); ?></b></p>
<p><b>DIRECCIÓN: <?php echo e($general['direccionCertificado']); ?></b></p>
<p><b>CANTIDAD DE INSTRUMENTOS: <?php echo e($cantidad); ?></b></p>
</td></tr></table>
<h2>INFORMACIÓN DE INSTRUMENTOS</h2>
<?php $__currentLoopData = $instrumentos; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $n => $i): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<h3>Instrumento <?php echo e($n + 1); ?>: <?php echo e($i['tipo']); ?></h3>
<table class="campos">
<colgroup><col style="width:54mm"><col style="width:4mm"><col style="width:128mm"></colgroup>
<?php $__currentLoopData = $i['campos']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $label => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<tr><td class="label"><?php echo e($label); ?></td><td class="sep">:</td><td class="valor"><?php echo e($value); ?></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</table>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body></html>
<?php /**PATH C:\Users\USER\Desktop\Daniel\mcp-gateway\entregas\actualizacion-pdf-solicitud-v1.21.1\sistema\resources\views/mcp/certificacion-solicitud-pdf.blade.php ENDPATH**/ ?>