<?php if (!is_logged_in()): ?>
<div class="px-4 py-2 text-center text-xs text-theme-muted border-b border-theme-light">
    <?php echo e(t('demo.banner')); ?> ·
    <a class="underline" href="https://github.com/lukashanes/foxdesk" rel="noopener noreferrer">GitHub</a>
</div>
<?php return; endif; ?>
<?php $demo_other_role = is_agent() ? 'client' : 'agent'; ?>
<div class="demo-bar">
    <span><?php echo e(t('demo.banner')); ?></span>
    <a href="https://github.com/lukashanes/foxdesk" rel="noopener noreferrer">GitHub</a>
    <form method="post" action="<?php echo e(url('login')); ?>">
        <?php echo csrf_field(); ?>
        <button type="submit" name="demo_role" value="<?php echo $demo_other_role; ?>" class="btn btn-secondary btn-sm"><?php echo e(t('demo.open_' . $demo_other_role)); ?></button>
    </form>
</div>
