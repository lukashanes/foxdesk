<?php
/** User list, filters, create form, and permission matrix. */
?>
        <!-- ============================================= -->
        <!-- USERS TAB (existing) -->
        <!-- ============================================= -->

        <div class="admin-two-column">
            <!-- Users List -->
            <div class="admin-main-column">
                <div class="admin-list-card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold text-theme-primary"><?php echo e(t('Users')); ?>
                            (<?php echo count($users); ?>)</h3>
                        <a class="btn btn-primary btn-sm" href="#new-user" data-create-panel data-close-label="<?php echo e(t('Close')); ?>">
                            <?php echo get_icon('plus', 'w-4 h-4'); ?><?php echo e(t('Add user')); ?>
                        </a>
                    </div>

                    <div class="admin-filter-bar">
                        <form method="get" class="flex flex-wrap items-end gap-3">
                            <input type="hidden" name="page" value="admin">
                            <input type="hidden" name="section" value="users">
                            <div>
                                <label class="block text-xs mb-1 text-theme-muted"><?php echo e(t('Time range')); ?></label>
                                <select name="time_range" id="users-time-range" class="form-select">
                                    <option value="all" <?php echo $time_range === 'all' ? 'selected' : ''; ?>>
                                        <?php echo e(t('All time')); ?>
                                    </option>
                                    <option value="this_week" <?php echo $time_range === 'this_week' ? 'selected' : ''; ?>>
                                        <?php echo e(t('This week')); ?>
                                    </option>
                                    <option value="this_month" <?php echo $time_range === 'this_month' ? 'selected' : ''; ?>>
                                        <?php echo e(t('This month')); ?>
                                    </option>
                                    <option value="last_month" <?php echo $time_range === 'last_month' ? 'selected' : ''; ?>>
                                        <?php echo e(t('Last month')); ?>
                                    </option>
                                    <option value="custom" <?php echo $time_range === 'custom' ? 'selected' : ''; ?>>
                                        <?php echo e(t('Custom range')); ?>
                                    </option>
                                </select>
                            </div>
                            <div id="users-custom-range"
                                class="flex flex-wrap items-end gap-3 <?php echo $time_range === 'custom' ? '' : 'hidden'; ?>">
                                <div>
                                    <label class="block text-xs mb-1 text-theme-muted"><?php echo e(t('From date')); ?></label>
                                    <input type="date" name="from_date" value="<?php echo e($from_date); ?>" class="form-input">
                                </div>
                                <div>
                                    <label class="block text-xs mb-1 text-theme-muted"><?php echo e(t('To date')); ?></label>
                                    <input type="date" name="to_date" value="<?php echo e($to_date); ?>" class="form-input">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-secondary btn-sm"><?php echo e(t('Apply')); ?></button>
                        </form>
                    </div>

                    <div class="admin-responsive-table-wrap">
                        <form method="get" id="user-filter-form" class="hidden">
                            <input type="hidden" name="page" value="admin">
                            <input type="hidden" name="section" value="users">
                            <?php if ($time_range !== 'all'): ?>
                                    <input type="hidden" name="time_range" value="<?php echo e($time_range); ?>">
                            <?php endif; ?>
                            <?php if ($from_date !== ''): ?>
                                    <input type="hidden" name="from_date" value="<?php echo e($from_date); ?>">
                            <?php endif; ?>
                            <?php if ($to_date !== ''): ?>
                                    <input type="hidden" name="to_date" value="<?php echo e($to_date); ?>">
                            <?php endif; ?>
                        </form>
                        <table class="admin-responsive-table admin-users-table tickets-table">
                            <thead class="bg-theme-secondary">
                                <tr class="border-b">
                                    <th class="px-4 py-2 text-left th-label">
                                        <?php echo e(t('Name')); ?>
                                    </th>
                                    <th class="px-4 py-2 text-left th-label w-32">
                                        <?php echo e(t('Company')); ?>
                                    </th>
                                    <th class="px-4 py-2 text-left th-label w-24">
                                        <?php echo e(t('Role')); ?>
                                    </th>
                                    <th class="px-4 py-2 text-left th-label w-28">
                                        <?php echo e(t('Logged time')); ?>
                                    </th>
                                    <th class="px-4 py-2 text-left th-label w-20">
                                        <?php echo e(t('Status')); ?>
                                    </th>
                                    <th class="px-4 py-2 text-right th-label w-40">
                                        <?php echo e(t('Actions')); ?>
                                    </th>
                                </tr>
                                <!-- Inline Filter Row -->
                                <tr class="border-b bg-theme-secondary">
                                    <th class="px-3 py-1.5">
                                        <input type="text" name="search" value="<?php echo e($filter_search); ?>"
                                            form="user-filter-form" placeholder="<?php echo e(t('Name or email...')); ?>"
                                            class="form-input form-input-sm w-full text-xs">
                                    </th>
                                    <th class="px-3 py-1.5">
                                        <!-- No filter for company -->
                                    </th>
                                    <th class="px-3 py-1.5">
                                        <select name="role" form="user-filter-form"
                                            class="form-select form-select-sm w-full text-xs"
                                            onchange="document.getElementById('user-filter-form').submit()">
                                            <option value=""><?php echo e(t('All')); ?></option>
                                            <option value="user" <?php echo $filter_role === 'user' ? 'selected' : ''; ?>>
                                                <?php echo e(t('User')); ?>
                                            </option>
                                            <option value="agent" <?php echo $filter_role === 'agent' ? 'selected' : ''; ?>>
                                                <?php echo e(t('Agent')); ?>
                                            </option>
                                            <option value="admin" <?php echo $filter_role === 'admin' ? 'selected' : ''; ?>>
                                                <?php echo e(t('Admin')); ?>
                                            </option>
                                        </select>
                                    </th>
                                    <th class="px-3 py-1.5">
                                        <!-- No filter for logged time -->
                                    </th>
                                    <th class="px-3 py-1.5">
                                        <select name="status" form="user-filter-form"
                                            class="form-select form-select-sm w-full text-xs"
                                            onchange="document.getElementById('user-filter-form').submit()">
                                            <option value=""><?php echo e(t('All')); ?></option>
                                            <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>
                                                <?php echo e(t('Active')); ?>
                                            </option>
                                            <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>><?php echo e(t('Archived')); ?></option>
                                        </select>
                                    </th>
                                    <th class="px-3 py-1.5 text-right">
                                        <button type="submit" form="user-filter-form" class="btn btn-primary btn-xs"
                                            title="<?php echo e(t('Apply')); ?>">
                                            <?php echo get_icon('search', 'w-3 h-3'); ?>
                                        </button>
                                        <?php if ($filter_search !== '' || $filter_role !== '' || $filter_status !== ''): ?>
                                                <a href="<?php echo url('admin', ['section' => 'users']); ?>"
                                                    class="btn btn-secondary btn-xs ml-1" title="<?php echo e(t('Clear')); ?>">
                                                    <?php echo get_icon('x', 'w-3 h-3'); ?>
                                                </a>
                                        <?php endif; ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <?php foreach ($users as $u): ?>
                                        <tr class="tr-hover">
                                            <td class="px-4 py-2.5 admin-responsive-primary" data-label="<?php echo e(t('Name')); ?>">
                                                <div class="flex items-center gap-2">
                                                    <?php echo render_user_avatar($u, 'sm'); ?>
                                                    <div class="admin-cell-main">
                                                        <span class="admin-cell-title text-sm text-theme-primary"><?php echo e($u['first_name'] . ' ' . $u['last_name']); ?></span>
                                                        <div class="admin-cell-subtitle text-xs text-theme-muted">
                                                            <?php echo e($u['email']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-2.5 text-xs" data-label="<?php echo e(t('Company')); ?>" style="color: var(--text-secondary);">
                                                <?php if (!empty($u['organization_name'])): ?>
                                                        <span class="admin-cell-muted text-theme-secondary"><?php echo e($u['organization_name']); ?></span>
                                                <?php else: ?>
                                                        <span class="text-theme-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-2.5" data-label="<?php echo e(t('Role')); ?>">
                                                <?php
                                                $role_labels = ['user' => t('User'), 'agent' => t('Agent'), 'admin' => t('Admin')];
                                                $role_badge = [
                                                    'user' => ['class' => '', 'style' => 'background: var(--surface-secondary); color: var(--text-secondary);'],
                                                    'agent' => ['class' => 'bg-blue-100 text-blue-600', 'style' => ''],
                                                    'admin' => ['class' => 'bg-purple-100 text-purple-600', 'style' => '']
                                                ];
                                                $badge = $role_badge[$u['role']] ?? $role_badge['user'];
                                                ?>
                                                <span class="badge text-xs <?php echo $badge['class']; ?>" <?php echo $badge['style'] ? ' style="' . $badge['style'] . '"' : ''; ?>>
                                                    <?php echo e($role_labels[$u['role']] ?? $u['role']); ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-2.5 text-xs" data-label="<?php echo e(t('Logged time')); ?>" style="color: var(--text-secondary);">
                                                <?php
                                                $total_minutes = $time_totals[$u['id']] ?? 0;
                                                echo $total_minutes > 0 ? e(format_duration_minutes($total_minutes)) : '<span class="text-theme-muted">-</span>';
                                                ?>
                                            </td>
                                            <td class="px-4 py-2.5" data-label="<?php echo e(t('Status')); ?>">
                                                <?php if ($u['is_active']): ?>
                                                        <span
                                                            class="text-xs px-2 py-0.5 rounded bg-green-100 text-green-600"><?php echo e(t('Active')); ?></span>
                                                <?php else: ?>
                                                        <span class="text-xs px-2 py-1 fd-rounded-pill bg-theme-tertiary text-theme-secondary"><?php echo e(t('Archived')); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-2.5 text-right admin-responsive-actions" data-label="<?php echo e(t('Actions')); ?>">
                                                <div class="flex items-center justify-end gap-1 relative z-10">
                                                    <?php if ($u['id'] != $_SESSION['user_id'] && (int) ($u['is_active'] ?? 0) === 1): ?>
                                                            <form method="post" action="index.php?page=impersonate" class="inline">
                                                                <?php echo csrf_field(); ?>
                                                                <input type="hidden" name="page" value="impersonate">
                                                                <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                                                <button type="submit"
                                                                    class="p-1.5 rounded hover:bg-purple-50 text-purple-500 hover:text-purple-700 transition-colors"
                                                                    title="<?php echo e(t('Log in as user')); ?>">
                                                                    <?php echo get_icon('user-check', 'w-4 h-4'); ?>
                                                                </button>
                                                            </form>
                                                    <?php endif; ?>
                                                    <a href="<?php echo url('user-profile', ['id' => $u['id']]); ?>"
                                                        class="p-1.5 rounded transition-colors text-theme-muted"
                                                        title="<?php echo e(t('Ticket history')); ?>">
                                                        <?php echo get_icon('clock', 'w-4 h-4'); ?>
                                                    </a>
                                                    <button type="button"
                                                        onclick='editUser(<?php echo json_encode($u, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                                                        class="p-1.5 rounded hover:bg-blue-50 dark:bg-blue-900/20 text-blue-500 hover:text-blue-700 transition-colors"
                                                        title="<?php echo e(t('Edit')); ?>">
                                                        <?php echo get_icon('edit', 'w-4 h-4'); ?>
                                                    </button>
                                                    <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                                            <form method="post" class="inline"
                                                                onsubmit="return confirm('<?php echo e($u['is_active']
                                                                    ? t('Are you sure you want to archive this user?')
                                                                    : t('Are you sure you want to permanently delete this archived user? Ticket ownership, comments, and time entries will be transferred to your account.')); ?>');">
                                                                <?php echo csrf_field(); ?>
                                                                <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
                                                                <input type="hidden" name="purge"
                                                                    value="<?php echo $u['is_active'] ? '0' : '1'; ?>">
                                                                <button type="submit" name="delete_user"
                                                                    class="p-1.5 rounded <?php echo $u['is_active']
                                                                        ? 'hover:bg-orange-50 text-orange-500 hover:text-orange-700 dark:text-orange-400 dark:hover:text-orange-300 dark:hover:bg-orange-900/30'
                                                                        : 'hover:bg-red-50 text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 dark:hover:bg-red-900/30'; ?> transition-colors"
                                                                    title="<?php echo e($u['is_active'] ? t('Archive user') : t('Delete permanently')); ?>">
                                                                    <?php echo get_icon($u['is_active'] ? 'archive' : 'trash', 'w-4 h-4'); ?>
                                                                </button>
                                                            </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Add New User -->
            <div class="admin-side-column" id="new-user">
                <div class="card card-body">
                    <h3 class="font-semibold mb-4 text-theme-primary"><?php echo e(t('Add user')); ?></h3>

                    <form method="post" class="space-y-4" id="addUserForm">
                        <?php echo csrf_field(); ?>
                        <div>
                            <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Email')); ?> *</label>
                            <input type="email" name="email" required class="form-input">
                        </div>

                        <?php if ($contact_phone_column_exists): ?>
                                <div>
                                    <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Phone')); ?></label>
                                    <input type="text" name="contact_phone" class="form-input">
                                </div>
                        <?php endif; ?>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('First name')); ?>
                                    *</label>
                                <input type="text" name="first_name" required class="form-input">
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Last name')); ?></label>
                                <input type="text" name="last_name" class="form-input">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Password')); ?>
                                *</label>
                            <input type="password" name="password" required minlength="6" class="form-input">
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Cost rate (per hour)')); ?></label>
                            <input type="number" name="cost_rate" step="0.01" min="0" class="form-input">
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Role')); ?></label>
                            <select name="role" id="add_role" onchange="togglePermissions('add')" class="form-select">
                                <option value="user"><?php echo e(t('User')); ?></option>
                                <option value="agent"><?php echo e(t('Agent')); ?></option>
                                <option value="admin"><?php echo e(t('Admin')); ?></option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Language')); ?></label>
                            <select name="language" class="form-select">
                                <option value=""><?php echo e(t('Use workspace default ({language})', [
                                    'language' => foxdesk_locale_option_label(foxdesk_workspace_language()),
                                ])); ?></option>
                                <?php foreach (get_supported_languages() as $code => $language): ?>
                                    <option value="<?php echo e($code); ?>"><?php echo e(foxdesk_locale_option_label($code)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if (!empty($organizations)): ?>
                                <div>
                                    <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Company')); ?></label>
                                    <select name="organization_id" id="add_organization_id" class="form-select">
                                        <option value=""><?php echo e(t('-- No organization --')); ?></option>
                                        <?php foreach ($organizations as $org): ?>
                                                <option value="<?php echo $org['id']; ?>"><?php echo e($org['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Organizations')); ?></label>
                                    <select name="organization_membership_ids[]" id="add_organization_membership_ids" multiple size="5"
                                        class="form-select text-sm">
                                        <?php foreach ($organizations as $org): ?>
                                                <option value="<?php echo $org['id']; ?>"><?php echo e($org['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="text-xs mt-1 text-theme-muted">
                                        <?php echo e(t('Ctrl+click to select multiple organizations.')); ?>
                                    </p>
                                </div>
                        <?php endif; ?>

                        <?php if ($notes_column_exists): ?>
                                <div>
                                    <label class="block text-sm font-medium mb-1 text-theme-secondary"><?php echo e(t('Notes')); ?></label>
                                    <textarea name="notes" rows="3" class="form-textarea"></textarea>
                                </div>
                        <?php endif; ?>

                        <?php if ($notification_preferences_available): ?>
                                <div class="border-t pt-4 space-y-2">
                                    <h4 class="text-sm font-semibold text-theme-secondary">
                                        <?php echo e(t('Notification settings')); ?>
                                    </h4>
                                    <label id="add_email_notifications_wrap" class="flex items-center text-sm">
                                        <input type="checkbox" name="email_notifications_enabled" id="add_email_notifications_enabled"
                                            class="mr-2" checked>
                                        <?php echo e(t('Enable email notifications')); ?>
                                    </label>
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="in_app_notifications_enabled" id="add_in_app_notifications_enabled"
                                            class="mr-2" checked>
                                        <?php echo e(t('Enable in-app notifications')); ?>
                                    </label>
                                    <label class="flex items-center text-sm ml-6">
                                        <input type="checkbox" name="in_app_sound_enabled" id="add_in_app_sound_enabled" class="mr-2">
                                        <?php echo e(t('Play notification sound')); ?>
                                    </label>
                                </div>
                        <?php endif; ?>

                        <!-- Permissions (show for agents and users) -->
                        <div id="add_permissions" class="hidden border-t pt-4">
                            <h4 class="text-sm font-semibold mb-3 text-theme-secondary">
                                <?php echo e(t('Permissions')); ?>
                            </h4>

                            <div class="space-y-3">
                                <div>
                                    <label class="block text-xs mb-2 text-theme-secondary"><?php echo e(t('Ticket scope:')); ?></label>
                                    <div class="space-y-2">
                                        <label class="flex items-center text-sm">
                                            <input type="radio" name="ticket_scope" value="all" class="mr-2">
                                            <?php echo e(t('All tickets')); ?>
                                        </label>
                                        <label class="flex items-center text-sm">
                                            <input type="radio" name="ticket_scope" value="assigned" class="mr-2">
                                            <?php echo e(t('Assigned tickets only')); ?>
                                        </label>
                                        <label class="flex items-center text-sm">
                                            <input type="radio" name="ticket_scope" value="organization" class="mr-2"
                                                id="add_scope_org">
                                            <?php echo e(t('Tickets from selected organizations')); ?>
                                        </label>
                                        <label class="flex items-center text-sm">
                                            <input type="radio" name="ticket_scope" value="own" checked class="mr-2">
                                            <?php echo e(t('Own tickets only')); ?>
                                        </label>
                                    </div>

                                    <?php if (!empty($organizations)): ?>
                                            <div id="add_org_select" class="mt-2 hidden">
                                                <label class="block text-xs mb-1 text-theme-muted"><?php echo e(t('Select organizations (multiple allowed)')); ?></label>
                                                <select name="scope_organization_ids[]" multiple size="5" class="form-select text-sm">
                                                    <?php foreach ($organizations as $org): ?>
                                                            <option value="<?php echo $org['id']; ?>"><?php echo e($org['name']); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <p class="text-xs mt-1 text-theme-muted">
                                                    <?php echo e(t('Ctrl+click to select multiple organizations.')); ?>
                                                </p>
                                            </div>
                                    <?php endif; ?>
                                </div>

                                <div id="add_can_archive_wrap">
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="can_archive" class="mr-2">
                                        <?php echo e(t('Can archive tickets')); ?>
                                    </label>
                                </div>
                                <div id="add_can_delete_tickets_permanently_wrap">
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="can_delete_tickets_permanently" class="mr-2">
                                        <?php echo e(t('Can permanently delete tickets')); ?>
                                    </label>
                                    <p class="text-xs mt-1 text-theme-muted">
                                        <?php echo e(t('Allows irreversible deletion of a ticket and all related data.')); ?>
                                    </p>
                                </div>
                                <div>
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="can_view_edit_history" class="mr-2">
                                        <?php echo e(t('Can view edit history')); ?>
                                    </label>
                                </div>
                                <div id="add_can_import_md_wrap">
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="can_import_md" class="mr-2">
                                        <?php echo e(t('Can import .md')); ?>
                                    </label>
                                </div>
                                <div>
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="can_view_time" class="mr-2">
                                        <?php echo e(t('Can view time entries')); ?>
                                    </label>
                                </div>
                                <div>
                                    <label class="flex items-center text-sm">
                                        <input type="checkbox" name="can_view_timeline" class="mr-2">
                                        <?php echo e(t('Can view activity timeline')); ?>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="border-t pt-4 mt-4" style="border-color: var(--border-primary);">
                            <label class="flex items-center text-sm cursor-pointer">
                                <input type="checkbox" name="send_welcome_email" class="mr-2">
                                <?php echo e(t('Send login credentials via email')); ?>
                            </label>
                        </div>

                        <button type="submit" name="add_user" class="btn btn-primary w-full">
                            <?php echo e(t('Add user')); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Permissions Matrix -->
        <div class="mt-3">
            <div class="card overflow-hidden">
                <div class="card-header flex items-center justify-between">
                    <div>
                        <h3 class="font-semibold text-theme-primary"><?php echo e(t('Permissions Matrix')); ?>
                        </h3>
                        <p class="text-sm mt-1 text-theme-muted">
                            <?php echo e(t('Overview of user access and permissions')); ?>
                        </p>
                    </div>
                    <button type="button" onclick="toggleMatrix()"
                        class="text-sm text-blue-500 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 transition-colors">
                        <span id="matrix-toggle-text"><?php echo e(t('Show')); ?></span>
                    </button>
                </div>

                <div id="permissions-matrix" class="hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-theme-secondary">
                                <tr>
                                    <th class="px-4 py-3 text-left font-medium text-theme-secondary">
                                        <?php echo e(t('User')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-left font-medium text-theme-secondary">
                                        <?php echo e(t('Role')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-left font-medium text-theme-secondary">
                                        <?php echo e(t('Ticket Scope')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-left font-medium text-theme-secondary">
                                        <?php echo e(t('Organizations')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-center font-medium text-theme-secondary">
                                        <?php echo e(t('Can Archive')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-center font-medium text-theme-secondary">
                                        <?php echo e(t('Can view edit history')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-center font-medium text-theme-secondary">
                                        <?php echo e(t('Can import .md')); ?>
                                    </th>
                                    <th class="px-4 py-3 text-center font-medium text-theme-secondary">
                                        <?php echo e(t('Status')); ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <?php foreach ($users as $u):
                                    $perms = [];
                                    if (!empty($u['permissions'])) {
                                        $perms = json_decode($u['permissions'], true) ?? [];
                                    }
                                    $ticket_scope = $perms['ticket_scope'] ?? ($u['role'] === 'admin' ? 'all' : 'own');
                                    $org_ids = $perms['organization_ids'] ?? [];
                                    $can_archive = !empty($perms['can_archive']);
                                    $can_view_edit_history = !empty($perms['can_view_edit_history']);
                                    $can_import_md = !empty($perms['can_import_md']);

                                    // Get organization names for display
                                    $org_names = [];
                                    if (!empty($org_ids)) {
                                        foreach ($organizations as $org) {
                                            if (in_array($org['id'], $org_ids)) {
                                                $org_names[] = $org['name'];
                                            }
                                        }
                                    }
                                    // Also include primary organization if set
                                    if (!empty($u['organization_name']) && !in_array($u['organization_name'], $org_names)) {
                                        array_unshift($org_names, $u['organization_name'] . ' ★');
                                    }

                                    // Scope labels
                                    $scope_labels = [
                                        'all' => t('All tickets'),
                                        'assigned' => t('Assigned only'),
                                        'organization' => t('Organization'),
                                        'own' => t('Own tickets')
                                    ];
                                    $scope_label = $scope_labels[$ticket_scope] ?? $ticket_scope;

                                    // Scope colors (class + style pairs)
                                    $scope_colors = [
                                        'all' => ['class' => 'bg-green-100 text-green-700', 'style' => ''],
                                        'assigned' => ['class' => 'bg-yellow-100 text-yellow-700', 'style' => ''],
                                        'organization' => ['class' => 'bg-blue-100 text-blue-700', 'style' => ''],
                                        'own' => ['class' => '', 'style' => 'background: var(--surface-secondary); color: var(--text-secondary);']
                                    ];
                                    $scope_color_data = $scope_colors[$ticket_scope] ?? ['class' => '', 'style' => 'background: var(--surface-secondary); color: var(--text-secondary);'];

                                    // Role colors (class + style pairs)
                                    $role_colors = [
                                        'admin' => ['class' => 'bg-purple-100 text-purple-700', 'style' => ''],
                                        'agent' => ['class' => 'bg-blue-100 text-blue-700', 'style' => ''],
                                        'user' => ['class' => '', 'style' => 'background: var(--surface-secondary); color: var(--text-secondary);']
                                    ];
                                    $role_color_data = $role_colors[$u['role']] ?? ['class' => '', 'style' => 'background: var(--surface-secondary); color: var(--text-secondary);'];
                                    ?>
                                        <tr class="tr-hover <?php echo $u['is_active'] ? '' : 'opacity-50'; ?>">
                                            <td class="px-4 py-3">
                                                <div class="flex items-center gap-2">
                                                    <?php echo render_user_avatar($u, 'xs'); ?>
                                                    <div>
                                                        <div class="font-medium text-theme-primary">
                                                            <?php echo e($u['first_name'] . ' ' . $u['last_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-theme-muted">
                                                            <?php echo e($u['email']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="text-xs px-2 py-0.5 rounded <?php echo $role_color_data['class']; ?>" <?php echo $role_color_data['style'] ? ' style="' . $role_color_data['style'] . '"' : ''; ?>>
                                                    <?php echo e(ucfirst($u['role'])); ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="text-xs px-2 py-0.5 rounded <?php echo $scope_color_data['class']; ?>"
                                                    <?php echo $scope_color_data['style'] ? ' style="' . $scope_color_data['style'] . '"' : ''; ?>>
                                                    <?php echo e($scope_label); ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <?php if ($u['role'] === 'admin'): ?>
                                                        <span class="text-xs italic text-theme-muted"><?php echo e(t('All organizations')); ?></span>
                                                <?php elseif (!empty($org_names)): ?>
                                                        <div class="flex flex-wrap gap-1">
                                                            <?php foreach (array_slice($org_names, 0, 3) as $name): ?>
                                                                    <span class="text-xs px-1.5 py-0.5 rounded"
                                                                        style="background: var(--surface-secondary); color: var(--text-secondary);"><?php echo e($name); ?></span>
                                                            <?php endforeach; ?>
                                                            <?php if (count($org_names) > 3): ?>
                                                                    <span class="text-xs text-theme-muted">+<?php echo count($org_names) - 3; ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                <?php else: ?>
                                                        <span class="text-xs text-theme-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <?php if ($u['role'] === 'admin'): ?>
                                                        <?php echo get_icon('check', 'w-4 h-4 text-green-500 mx-auto'); ?>
                                                <?php elseif ($can_archive): ?>
                                                        <?php echo get_icon('check', 'w-4 h-4 text-green-500 mx-auto'); ?>
                                                <?php else: ?>
                                                        <?php echo get_icon('x', 'w-4 h-4 text-gray-400 mx-auto'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <?php if ($u['role'] === 'admin'): ?>
                                                        <?php echo get_icon('check', 'w-4 h-4 text-green-500 mx-auto'); ?>
                                                <?php elseif ($can_view_edit_history): ?>
                                                        <?php echo get_icon('check', 'w-4 h-4 text-green-500 mx-auto'); ?>
                                                <?php else: ?>
                                                        <?php echo get_icon('x', 'w-4 h-4 text-gray-400 mx-auto'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <?php if ($u['role'] === 'admin'): ?>
                                                        <?php echo get_icon('check', 'w-4 h-4 text-green-500 mx-auto'); ?>
                                                <?php elseif ($can_import_md): ?>
                                                        <?php echo get_icon('check', 'w-4 h-4 text-green-500 mx-auto'); ?>
                                                <?php else: ?>
                                                        <?php echo get_icon('x', 'w-4 h-4 text-gray-400 mx-auto'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <?php if ($u['is_active']): ?>
                                                        <span
                                                            class="text-xs px-2 py-0.5 rounded bg-green-100 text-green-600"><?php echo e(t('Active')); ?></span>
                                                <?php else: ?>
                                                        <span
                                                            class="text-xs px-2 py-0.5 rounded bg-red-100 text-red-600"><?php echo e(t('Inactive')); ?></span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Legend -->
                    <div class="px-6 py-3 border-t"
                        style="background: var(--surface-secondary); border-color: var(--border-light);">
                        <div class="flex flex-wrap gap-3 text-xs text-theme-secondary">
                            <div>
                                <span class="font-medium"><?php echo e(t('Ticket Scope:')); ?></span>
                                <span
                                    class="ml-2 px-1.5 py-0.5 rounded bg-green-100 text-green-700"><?php echo e(t('All')); ?></span>
                                <span
                                    class="ml-1 px-1.5 py-0.5 rounded bg-yellow-100 text-yellow-700"><?php echo e(t('Assigned')); ?></span>
                                <span
                                    class="ml-1 px-1.5 py-0.5 rounded bg-blue-100 text-blue-700"><?php echo e(t('Org')); ?></span>
                                <span class="ml-1 px-1.5 py-0.5 rounded"
                                    style="background: var(--surface-secondary); color: var(--text-secondary);"><?php echo e(t('Own')); ?></span>
                            </div>
                            <div>
                                <span class="font-medium"><?php echo e(t('Organizations:')); ?></span>
                                <span class="ml-2">★ = <?php echo e(t('Primary organization')); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
            function toggleMatrix() {
                const matrix = document.getElementById('permissions-matrix');
                const toggleText = document.getElementById('matrix-toggle-text');
                if (matrix.classList.contains('hidden')) {
                    matrix.classList.remove('hidden');
                    toggleText.textContent = '<?php echo e(t('Hide')); ?>';
                } else {
                    matrix.classList.add('hidden');
                    toggleText.textContent = '<?php echo e(t('Show')); ?>';
                }
            }
        </script>
