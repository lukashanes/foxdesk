<form method="post" action="<?php echo e(url('logout')); ?>">
    <?php echo csrf_field(); ?>
    <button type="submit" role="menuitem"
        class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-red-600 transition-colors hover:bg-red-50">
        <?php echo get_icon('sign-out-alt', 'w-4 h-4'); ?>
        <span><?php echo e(t('Sign out')); ?></span>
    </button>
</form>
