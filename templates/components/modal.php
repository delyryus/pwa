<?php
/**
 * templates/components/modal.php
 * Componente modal reutilizable
 * 
 * Parámetros:
 * - $id: ID único del modal
 * - $title: Título del modal
 * - $body: Contenido del cuerpo del modal
 * - $footer: Contenido del footer (opcional)
 * - $size: 'sm', 'lg', 'xl' (opcional)
 */

$modalId = $id ?? 'modal-' . uniqid();
$modalTitle = $title ?? 'Modal';
$modalBody = $body ?? '';
$modalFooter = $footer ?? '';
$modalSize = $size ?? '';

$sizeClass = '';
switch ($modalSize) {
    case 'sm':
        $sizeClass = 'modal-sm';
        break;
    case 'lg':
        $sizeClass = 'modal-lg';
        break;
    case 'xl':
        $sizeClass = 'modal-xl';
        break;
}
?>

<div class="modal-overlay" id="<?php echo htmlspecialchars($modalId); ?>" onclick="if(event.target===this) closeModal('<?php echo htmlspecialchars($modalId); ?>')">
    <div class="modal <?php echo $sizeClass; ?>">
        <div class="modal-header">
            <h3><?php echo htmlspecialchars($modalTitle); ?></h3>
            <button class="modal-close" onclick="closeModal('<?php echo htmlspecialchars($modalId); ?>')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="modal-body">
            <?php echo $modalBody; ?>
        </div>
        
        <?php if (!empty($modalFooter)): ?>
        <div class="modal-footer">
            <?php echo $modalFooter; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function openModal(modalId) {
    document.getElementById(modalId).classList.add('active');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('active');
}
</script>
