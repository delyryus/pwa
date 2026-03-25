<?php
/**
 * includes/TemplateHelper.php
 * Utilidades para templates y componentes
 */

class TemplateHelper {
    
    /**
     * Renderizar un componente con variables
     */
    public static function component($name, $vars = array()) {
        $file = __DIR__ . '/../templates/components/' . $name . '.php';
        if (!file_exists($file)) {
            return '<!-- Componente no encontrado: ' . htmlspecialchars($name) . ' -->';
        }
        
        extract($vars);
        ob_start();
        include $file;
        return ob_get_clean();
    }
    
    /**
     * Renderizar un partial con variables
     */
    public static function partial($name, $vars = array()) {
        $file = __DIR__ . '/../templates/partials/' . $name . '.php';
        if (!file_exists($file)) {
            return '<!-- Partial no encontrado: ' . htmlspecialchars($name) . ' -->';
        }
        
        extract($vars);
        ob_start();
        include $file;
        return ob_get_clean();
    }
    
    /**
     * Renderizar un layout
     */
    public static function layout($name, $vars = array()) {
        $file = __DIR__ . '/../templates/layouts/' . $name . '.php';
        if (!file_exists($file)) {
            trigger_error('Layout no encontrado: ' . $name, E_USER_ERROR);
        }
        
        extract($vars);
        include $file;
    }
    
    /**
     * Obtener CSS de variables globales
     */
    public static function getCssVariables() {
        $primaryColor = '#1a237e';
        $primaryLight = '#3949ab';
        $accentColor = '#64b5f6';
        $successColor = '#28a745';
        $dangerColor = '#e74c3c';
        $warningColor = '#f39c12';
        
        return array(
            'primary' => $primaryColor,
            'primary-light' => $primaryLight,
            'accent' => $accentColor,
            'success' => $successColor,
            'danger' => $dangerColor,
            'warning' => $warningColor
        );
    }
    
    /**
     * Obtener URL relativa segura
     */
    public static function url($path) {
        return htmlspecialchars(ltrim($path, '/'), ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Formatear número para mostrar
     */
    public static function formatNumber($number) {
        return number_format($number, 0, ',', '.');
    }
    
    /**
     * Obtener clase CSS para status
     */
    public static function getStatusClass($status) {
        $status = strtoupper($status);
        
        $classMap = array(
            'DI' => 'status-dirty',
            'DIRTY' => 'status-dirty',
            'CL' => 'status-clean',
            'CLEAN' => 'status-clean',
            'INS' => 'status-inspected',
            'INSPECTED' => 'status-inspected',
            'IP' => 'status-inspected',
            'PU' => 'status-pickup',
            'PICKUP' => 'status-pickup',
            'OO' => 'status-oo',
            'OOS' => 'status-oo',
            'OUTOFORDER' => 'status-oo',
        );
        
        return $classMap[$status] ?? '';
    }
    
    /**
     * Obtener badge de FO status
     */
    public static function getFOBadge($status) {
        $status = strtoupper($status);
        
        if ($status === 'OCC' || $status === 'OCCUPIED') {
            return '<span class="badge badge-primary">OCC</span>';
        } elseif ($status === 'VAC' || $status === 'VACANT') {
            return '<span class="badge badge-success">VAC</span>';
        }
        
        return '';
    }
}
