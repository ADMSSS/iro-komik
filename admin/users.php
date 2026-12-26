<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin(true);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_admin') {
            $newId = AdminSystemModel::createAdminAccount(
                $admin,
                (string) ($_POST['username'] ?? ''),
                (string) ($_POST['display_name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? '')
            );
            admin_flash('Akun Admin baru berhasil dibuat (ID #' . $newId . ').');
        } elseif ($action === 'toggle_status') {
            AdminSystemModel::updateAccountStatus(
                $admin,
                (int) ($_POST['target_user_id'] ?? 0),
                (string) ($_POST['status'] ?? '')
            );
            admin_flash('Status akun berhasil diperbarui.');
        }
    } catch (Throwable $e) {
        admin_flash('Gagal: ' . $e->getMessage(), 'error');
    }
    admin_redirect('users.php');
}

$roleFilter = isset($_GET['role']) && is_string($_GET['role']) ? $_GET['role'] : 'all';
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$accounts = AdminSystemModel::listUsersAndStaff($roleFilter, $search);

admin_render_header('Kelola User & Staf Admin', 'users', $admin);
?>
<section class="admin-card">
  <h2 class="admin-card-title">Tambah Akun Admin Baru</h2>
  <form method="post" action="<?php echo e(base_url('admin/users.php')); ?>">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="create_admin">
    <div class="admin-grid-2">
      <div class="field">
        <label for="newAdmUser">Username *</label>
        <input type="text" id="newAdmUser" name="username" class="input" required placeholder="editor_satu">
      </div>
      <div class="field">
        <label for="newAdmName">Nama Tampilan *</label>
        <input type="text" id="newAdmName" name="display_name" class="input" required placeholder="Editor Komik">
      </div>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="newAdmEmail">Email *</label>
        <input type="email" id="newAdmEmail" name="email" class="input" required placeholder="editor@irokomik.local">
      </div>
      <div class="field">
        <label for="newAdmPass">Password (min 8 karakter) *</label>
        <input type="password" id="newAdmPass" name="password" class="input" minlength="8" required>
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Buat Akun Admin</button>
  </form>
</section>

<section class="admin-card">
  <div class="field-row" style="justify-content:space-between;margin-bottom:12px;">
    <h2 class="admin-card-title" style="margin:0;">Daftar Akun (<?php echo count($accounts); ?>)</h2>
    <form method="get" action="<?php echo e(base_url('admin/users.php')); ?>" class="field-row">
      <label class="sr-only" for="filterRole">Filter peran</label>
      <select id="filterRole" name="role" class="select" style="width:150px;">
        <?php foreach (array('all' => 'Semua Role', 'super_admin' => 'Super Admin', 'admin' => 'Admin', 'user' => 'User') as $k => $lbl): ?>
          <option value="<?php echo e($k); ?>"<?php echo $roleFilter === $k ? ' selected' : ''; ?>><?php echo e($lbl); ?></option>
        <?php endforeach; ?>
      </select>
      <label class="sr-only" for="filterSearch">Cari akun</label>
      <input type="search" id="filterSearch" name="q" class="input" style="width:200px;" value="<?php echo e($search); ?>" placeholder="Cari username/email...">
      <button type="submit" class="btn btn-sm">Filter</button>
    </form>
  </div>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Akun</th><th>Email</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($accounts as $acc): ?>
          <?php $isSelf = ((int) $acc['id']) === ((int) $admin['id']); ?>
          <?php $isActive = ((string) $acc['status']) === 'active'; ?>
          <tr>
            <td>
              <strong><?php echo e((string) $acc['display_name']); ?></strong>
              <div class="muted" style="font-size:0.75rem;">@<?php echo e((string) $acc['username']); ?></div>
            </td>
            <td><?php echo e((string) $acc['email']); ?></td>
            <td><span class="badge <?php echo $acc['role'] === 'super_admin' ? 'badge-gold' : ($acc['role'] === 'admin' ? 'badge-accent' : ''); ?>"><?php echo e((string) $acc['role']); ?></span></td>
            <td><?php echo $isActive ? 'Aktif' : 'Banned'; ?></td>
            <td>
              <?php if ($isSelf): ?>
                <span class="muted" style="font-size:0.78rem;">Akun Anda</span>
              <?php else: ?>
                <form method="post" action="<?php echo e(base_url('admin/users.php')); ?>">
                  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="target_user_id" value="<?php echo (int) $acc['id']; ?>">
                  <input type="hidden" name="status" value="<?php echo $isActive ? 'banned' : 'active'; ?>">
                  <button type="submit" class="btn btn-sm <?php echo $isActive ? 'btn-danger' : 'btn-primary'; ?>" data-confirm="<?php echo $isActive ? 'Ban akun ini?' : 'Aktifkan kembali akun ini?'; ?>">
                    <?php echo $isActive ? 'Ban' : 'Aktifkan'; ?>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php
admin_render_footer();
