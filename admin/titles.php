<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';
require_once dirname(__DIR__) . '/models/GamificationModel.php';

$admin = require_admin(true);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_mission') {
            $missionId = (int) ($_POST['mission_id'] ?? 0);
            GamificationModel::saveMission($admin, $_POST, $missionId > 0 ? $missionId : null);
            admin_flash($missionId > 0 ? 'Misi gelar berhasil diperbarui.' : 'Misi gelar baru berhasil ditambahkan.');
        } elseif ($action === 'toggle_mission') {
            $missionId = (int) ($_POST['mission_id'] ?? 0);
            if (GamificationModel::toggleMission($admin, $missionId)) {
                admin_flash('Status aktif misi gelar berhasil diubah.');
            } else {
                admin_flash('Misi gelar tidak ditemukan.', 'error');
            }
        } elseif ($action === 'delete_mission') {
            $missionId = (int) ($_POST['mission_id'] ?? 0);
            if (GamificationModel::deleteMission($admin, $missionId)) {
                admin_flash('Misi gelar berhasil dihapus.');
            } else {
                admin_flash('Misi gelar tidak ditemukan.', 'error');
            }
        }
    } catch (Throwable $e) {
        admin_flash('Gagal: ' . $e->getMessage(), 'error');
    }
    admin_redirect('titles.php');
}

$missions = GamificationModel::listMissions(false);
$genres = db()->query('SELECT id, name, slug FROM genres ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

$editing = null;
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
if ($editId > 0) {
    $editing = GamificationModel::getMissionById($editId);
}

$curType = $editing !== null ? (string) $editing['condition_type'] : 'comics_read_genre';
$curTarget = $editing !== null ? (string) $editing['condition_target'] : '';
$curTier = $editing !== null ? (string) $editing['tier'] : 'rare';
$curThreshold = $editing !== null ? (int) $editing['threshold'] : 100;
$curActive = $editing === null || !empty($editing['is_active']);
$curTargetKind = isset(GamificationModel::CONDITION_TYPES[$curType])
    ? (string) GamificationModel::CONDITION_TYPES[$curType]['target']
    : 'none';

$tierLabels = array(
    'common' => 'Common (Standar)',
    'uncommon' => 'Uncommon (Menengah)',
    'rare' => 'Rare (Langka)',
    'epic' => 'Epic (Istimewa)',
);

admin_render_header('Misi & Gelar Pembaca', 'titles', $admin);
?>
<section class="admin-card">
  <div class="field-row" style="justify-content:space-between;margin-bottom:10px;">
    <div>
      <h2 class="admin-card-title" style="margin:0;"><?php echo $editing !== null ? 'Edit Misi Gelar' : 'Buat Misi Gelar Baru'; ?></h2>
      <p class="muted" style="margin:4px 0 0;font-size:0.84rem;">
        Hanya Super Admin yang dapat membuat dan mengatur syarat pembukaan gelar pembaca (misalnya: minimal baca 100 judul bergenre tertentu).
      </p>
    </div>
    <?php if ($editing !== null): ?>
      <a class="btn btn-sm" href="<?php echo e(base_url('admin/titles.php')); ?>">+ Misi Baru</a>
    <?php endif; ?>
  </div>

  <form method="post" action="<?php echo e(base_url('admin/titles.php')); ?>" id="titleMissionForm">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_mission">
    <input type="hidden" name="mission_id" value="<?php echo $editing !== null ? (int) $editing['id'] : 0; ?>">

    <div class="admin-grid-2">
      <div class="field">
        <label for="missionLabel">Nama Gelar *</label>
        <input type="text" id="missionLabel" name="label" class="input" maxlength="100" required value="<?php echo e((string) ($editing['label'] ?? '')); ?>" placeholder="Contoh: Legenda Aksi">
      </div>
      <div class="field">
        <label for="missionTier">Tier Gelar *</label>
        <select id="missionTier" name="tier" class="select">
          <?php foreach ($tierLabels as $tk => $tl): ?>
            <option value="<?php echo e($tk); ?>"<?php echo $curTier === $tk ? ' selected' : ''; ?>><?php echo e($tl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="admin-grid-2">
      <div class="field">
        <label for="missionCondType">Jenis Syarat Misi *</label>
        <select id="missionCondType" name="condition_type" class="select">
          <?php foreach (GamificationModel::CONDITION_TYPES as $ck => $meta): ?>
            <option value="<?php echo e($ck); ?>" data-target-kind="<?php echo e((string) $meta['target']); ?>"<?php echo $curType === $ck ? ' selected' : ''; ?>>
              <?php echo e((string) $meta['label']); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" id="missionThresholdWrap"<?php echo $curType === 'account_active' ? ' hidden' : ''; ?>>
        <label for="missionThreshold">Target Minimal (X) *</label>
        <input type="number" id="missionThreshold" name="threshold" class="input" min="1" max="100000" value="<?php echo $curThreshold; ?>" required>
      </div>
    </div>

    <div class="admin-grid-2">
      <div class="field" id="missionGenreWrap"<?php echo $curTargetKind !== 'genre' ? ' hidden' : ''; ?>>
        <label for="missionGenre">Pilih Genre Target *</label>
        <select id="missionGenre" name="condition_target_genre" class="select">
          <option value="">-- Pilih Genre --</option>
          <?php foreach ($genres as $g): ?>
            <option value="<?php echo e((string) $g['slug']); ?>"<?php echo ($curTargetKind === 'genre' && $curTarget === (string) $g['slug']) ? ' selected' : ''; ?>>
              <?php echo e((string) $g['name']); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" id="missionComicTypeWrap"<?php echo $curTargetKind !== 'comic_type' ? ' hidden' : ''; ?>>
        <label for="missionComicType">Pilih Tipe Komik Target *</label>
        <select id="missionComicType" name="condition_target_type" class="select">
          <?php foreach (GamificationModel::COMIC_TYPES as $ctKey => $ctLabel): ?>
            <option value="<?php echo e($ctKey); ?>"<?php echo ($curTargetKind === 'comic_type' && $curTarget === $ctKey) ? ' selected' : ''; ?>>
              <?php echo e($ctLabel); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="missionCode">Kode Unik (opsional)</label>
        <input type="text" id="missionCode" name="code" class="input" maxlength="64" value="<?php echo e((string) ($editing['code'] ?? '')); ?>" placeholder="Otomatis dari nama gelar jika kosong">
      </div>
    </div>

    <div class="field">
      <label for="missionDesc">Deskripsi Misi (opsional — otomatis dibuat dari syarat jika dikosongkan)</label>
      <input type="text" id="missionDesc" name="description" class="input" maxlength="255" value="<?php echo e((string) ($editing['description'] ?? '')); ?>" placeholder="Contoh: Baca minimal 100 judul komik bergenre Action.">
    </div>

    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="is_active" value="1"<?php echo $curActive ? ' checked' : ''; ?>>
        <span>Aktifkan misi agar dapat diperoleh pembaca</span>
      </label>
    </div>

    <button type="submit" class="btn btn-primary"><?php echo $editing !== null ? 'Simpan Perubahan Misi' : 'Tambah Misi Gelar'; ?></button>
  </form>
</section>

<section class="admin-card">
  <h2 class="admin-card-title">Daftar Misi Gelar (<?php echo count($missions); ?>)</h2>
  <?php if (count($missions) === 0): ?>
    <p class="muted" style="margin:0;">Belum ada misi gelar. Tambahkan misi pertama di formulir atas.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Gelar</th>
            <th>Syarat Misi</th>
            <th>Status</th>
            <th>Peraih</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($missions as $m): ?>
            <?php
              $badgeCls = $m['tier'] === 'epic' ? 'badge-gold' : ($m['tier'] === 'rare' ? 'badge-accent' : '');
            ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                  <span class="badge <?php echo $badgeCls; ?>"><?php echo e((string) $m['label']); ?></span>
                </div>
                <div class="muted" style="font-size:0.74rem;margin-top:4px;">
                  <code><?php echo e((string) $m['code']); ?></code> &middot; <?php echo e(ucfirst((string) $m['tier'])); ?>
                </div>
              </td>
              <td>
                <div style="font-weight:600;font-size:0.86rem;"><?php echo e((string) $m['requirement_text']); ?></div>
                <?php if ($m['description'] !== '' && $m['description'] !== $m['requirement_text'] . '.'): ?>
                  <div class="muted" style="font-size:0.78rem;margin-top:2px;"><?php echo e((string) $m['description']); ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?php echo $m['is_active'] ? 'badge-accent' : ''; ?>">
                  <?php echo $m['is_active'] ? 'Aktif' : 'Nonaktif'; ?>
                </span>
              </td>
              <td><?php echo (int) $m['unlocked_count']; ?> pembaca</td>
              <td>
                <div class="field-row">
                  <a class="btn btn-sm" href="<?php echo e(base_url('admin/titles.php?edit=' . (int) $m['id'])); ?>">Edit</a>
                  <form method="post" action="<?php echo e(base_url('admin/titles.php')); ?>">
                    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="toggle_mission">
                    <input type="hidden" name="mission_id" value="<?php echo (int) $m['id']; ?>">
                    <button type="submit" class="btn btn-sm"><?php echo $m['is_active'] ? 'Nonaktifkan' : 'Aktifkan'; ?></button>
                  </form>
                  <form method="post" action="<?php echo e(base_url('admin/titles.php')); ?>">
                    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="delete_mission">
                    <input type="hidden" name="mission_id" value="<?php echo (int) $m['id']; ?>">
                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus misi gelar ini? Pembaca baru tidak akan bisa membuka gelar ini lagi.">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php
admin_render_footer();
