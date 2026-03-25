<?php
/**
 * tools/generate-pwa-icons.php
 * Genera todos los iconos necesarios para PWA desde una imagen base
 * 
 * Uso: php generate-pwa-icons.php /path/to/logo.png
 * 
 * Requiere: PHP GD extension
 */

if (php_sapi_name() !== 'cli') {
    die('Este script debe ejecutarse desde línea de comandos');
}

// Tamaños de iconos necesarios
$sizes = [
    16, 32, 72, 96, 128, 144, 152, 167, 180, 192, 384, 512
];

// Splash screens para iOS
$splashSizes = [
    ['width' => 640, 'height' => 1136],   // iPhone 5
    ['width' => 750, 'height' => 1334],   // iPhone 6/7/8
    ['width' => 1242, 'height' => 2208],  // iPhone 6/7/8 Plus
    ['width' => 1125, 'height' => 2436],  // iPhone X/XS
    ['width' => 1242, 'height' => 2688],  // iPhone XS Max
    ['width' => 828, 'height' => 1792],   // iPhone XR
];

// Directorio de salida
$outputDir = __DIR__ . '/../assets/icons';

// Verificar argumentos
if (!isset($argv[1])) {
    echo "Uso: php generate-pwa-icons.php /path/to/logo.png\n";
    echo "\nSi no tienes una imagen, se generará un icono placeholder.\n";
    
    // Generar placeholder
    $generatePlaceholder = true;
} else {
    $sourcePath = $argv[1];
    
    if (!file_exists($sourcePath)) {
        die("Error: No se encontró el archivo: $sourcePath\n");
    }
    
    $generatePlaceholder = false;
}

// Crear directorio si no existe
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0755, true);
    echo "Directorio creado: $outputDir\n";
}

// Verificar GD
if (!extension_loaded('gd')) {
    die("Error: La extensión GD no está instalada.\n");
}

/**
 * Genera un icono placeholder con las iniciales "HK"
 */
function generatePlaceholderIcon($size, $outputPath) {
    $image = imagecreatetruecolor($size, $size);
    
    // Colores
    $bgColor = imagecolorallocate($image, 26, 35, 126); // #1a237e
    $textColor = imagecolorallocate($image, 255, 255, 255);
    
    // Fondo
    imagefill($image, 0, 0, $bgColor);
    
    // Texto "HK"
    $fontSize = $size * 0.35;
    $text = "HK";
    
    // Usar fuente por defecto si no hay TTF
    $fontFile = __DIR__ . '/arial.ttf';
    
    if (file_exists($fontFile)) {
        $bbox = imagettfbbox($fontSize, 0, $fontFile, $text);
        $textWidth = abs($bbox[2] - $bbox[0]);
        $textHeight = abs($bbox[7] - $bbox[1]);
        $x = ($size - $textWidth) / 2;
        $y = ($size + $textHeight) / 2;
        imagettftext($image, $fontSize, 0, $x, $y, $textColor, $fontFile, $text);
    } else {
        // Usar fuente built-in
        $font = 5; // Fuente más grande disponible
        $textWidth = imagefontwidth($font) * strlen($text);
        $textHeight = imagefontheight($font);
        $x = ($size - $textWidth) / 2;
        $y = ($size - $textHeight) / 2;
        imagestring($image, $font, $x, $y, $text, $textColor);
    }
    
    // Guardar
    imagepng($image, $outputPath);
    imagedestroy($image);
    
    return true;
}

/**
 * Redimensiona una imagen manteniendo proporciones y transparencia
 */
function resizeImage($sourcePath, $targetSize, $outputPath) {
    $imageInfo = getimagesize($sourcePath);
    $mimeType = $imageInfo['mime'];
    
    switch ($mimeType) {
        case 'image/png':
            $source = imagecreatefrompng($sourcePath);
            break;
        case 'image/jpeg':
            $source = imagecreatefromjpeg($sourcePath);
            break;
        case 'image/gif':
            $source = imagecreatefromgif($sourcePath);
            break;
        default:
            return false;
    }
    
    $sourceWidth = imagesx($source);
    $sourceHeight = imagesy($source);
    
    // IMPORTANTE: Preservar transparencia del source
    imagealphablending($source, false);
    imagesavealpha($source, true);
    
    // Crear imagen destino CON TRANSPARENCIA
    $dest = imagecreatetruecolor($targetSize, $targetSize);
    
    // Configurar transparencia en destino - SIN imagecolortransparent()
    imagealphablending($dest, false);
    imagesavealpha($dest, true);
    
    // Llenar con transparencia pura (alpha = 127 = totalmente transparente)
    $transparent = imagecolorallocatealpha($dest, 0, 0, 0, 127);
    imagefilledrectangle($dest, 0, 0, $targetSize, $targetSize, $transparent);
    
    // Redimensionar preservando alpha del source
    imagecopyresampled($dest, $source, 0, 0, 0, 0, $targetSize, $targetSize, $sourceWidth, $sourceHeight);
    
    // Guardar PNG con máxima compresión pero preservando transparencia
    imagepng($dest, $outputPath, 9);
    
    imagedestroy($source);
    imagedestroy($dest);
    
    return true;
}

/**
 * Genera splash screen para iOS
 */
function generateSplashScreen($width, $height, $outputPath, $iconPath = null) {
    $image = imagecreatetruecolor($width, $height);
    
    // Fondo gradiente
    $startColor = [26, 35, 126]; // #1a237e
    $endColor = [57, 73, 171];   // #3949ab
    
    for ($y = 0; $y < $height; $y++) {
        $ratio = $y / $height;
        $r = $startColor[0] + ($endColor[0] - $startColor[0]) * $ratio;
        $g = $startColor[1] + ($endColor[1] - $startColor[1]) * $ratio;
        $b = $startColor[2] + ($endColor[2] - $startColor[2]) * $ratio;
        $color = imagecolorallocate($image, $r, $g, $b);
        imageline($image, 0, $y, $width, $y, $color);
    }
    
    // Agregar icono en el centro si existe
    if ($iconPath && file_exists($iconPath)) {
        $icon = imagecreatefrompng($iconPath);
        $iconSize = min($width, $height) * 0.3;
        
        $iconResized = imagecreatetruecolor($iconSize, $iconSize);
        imagealphablending($iconResized, false);
        imagesavealpha($iconResized, true);
        imagecopyresampled($iconResized, $icon, 0, 0, 0, 0, $iconSize, $iconSize, imagesx($icon), imagesy($icon));
        
        $x = ($width - $iconSize) / 2;
        $y = ($height - $iconSize) / 2;
        
        imagecopy($image, $iconResized, $x, $y, 0, 0, $iconSize, $iconSize);
        imagedestroy($icon);
        imagedestroy($iconResized);
    }
    
    imagepng($image, $outputPath);
    imagedestroy($image);
    
    return true;
}

// ============================================
// GENERAR ICONOS
// ============================================

echo "\n=== Generando iconos PWA ===\n\n";

foreach ($sizes as $size) {
    $outputPath = "$outputDir/icon-{$size}x{$size}.png";
    
    if ($generatePlaceholder) {
        if (generatePlaceholderIcon($size, $outputPath)) {
            echo "✓ Generado: icon-{$size}x{$size}.png (placeholder)\n";
        }
    } else {
        if (resizeImage($sourcePath, $size, $outputPath)) {
            echo "✓ Generado: icon-{$size}x{$size}.png\n";
        }
    }
}

// Favicon
copy("$outputDir/icon-32x32.png", "$outputDir/favicon.ico");
echo "✓ Generado: favicon.ico\n";

// Badge para notificaciones
if ($generatePlaceholder) {
    generatePlaceholderIcon(72, "$outputDir/badge-72x72.png");
} else {
    resizeImage($sourcePath, 72, "$outputDir/badge-72x72.png");
}
echo "✓ Generado: badge-72x72.png\n";

// ============================================
// GENERAR SPLASH SCREENS
// ============================================

echo "\n=== Generando splash screens ===\n\n";

$iconPath = "$outputDir/icon-512x512.png";

foreach ($splashSizes as $splash) {
    $outputPath = "$outputDir/splash-{$splash['width']}x{$splash['height']}.png";
    
    if (generateSplashScreen($splash['width'], $splash['height'], $outputPath, $iconPath)) {
        echo "✓ Generado: splash-{$splash['width']}x{$splash['height']}.png\n";
    }
}

// ============================================
// GENERAR browserconfig.xml
// ============================================

$browserConfig = '<?xml version="1.0" encoding="utf-8"?>
<browserconfig>
    <msapplication>
        <tile>
            <square70x70logo src="/assets/icons/icon-72x72.png"/>
            <square150x150logo src="/assets/icons/icon-152x152.png"/>
            <square310x310logo src="/assets/icons/icon-384x384.png"/>
            <TileColor>#1a237e</TileColor>
        </tile>
    </msapplication>
</browserconfig>';

file_put_contents("$outputDir/browserconfig.xml", $browserConfig);
echo "\n✓ Generado: browserconfig.xml\n";

// ============================================
// RESUMEN
// ============================================

echo "\n=== Generación completada ===\n";
echo "Directorio: $outputDir\n";
echo "Total de archivos: " . count(glob("$outputDir/*")) . "\n\n";

echo "Próximos pasos:\n";
echo "1. Copiar la carpeta 'assets/icons' al directorio público del proyecto\n";
echo "2. Incluir pwa-head.php en el <head> de tus páginas\n";
echo "3. Incluir pwa-scripts.php antes de </body>\n";
echo "4. Copiar sw.js y manifest.json a la raíz del proyecto\n";
echo "5. Configurar HTTPS en producción\n";