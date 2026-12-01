<?php
$editing = $user !== null;
// Head Librarian accounts: position and user level are fixed (shown, but not editable).
$isHead = $editing && $user['role'] === \App\Models\UserModel::HEAD;
?>
<?= $this->extend('layouts/app') ?>
<?= $this->section('title') ?><?= $editing ? 'Edit staff account' : 'Add staff' ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<a class="small d-inline-block mb-3" href="<?= site_url('staff') ?>"><i class="bi bi-arrow-left"></i> User Management · Staff</a>
<div class="panel" style="max-width: 760px">
    <form method="post" action="<?= site_url($editing ? 'staff/' . $user['id'] . '/update' : 'staff/create') ?>">
        <?= csrf_field() ?>
        <div class="row g-3">
            <?php
            // Staff ID = fixed prefix (LS- / HL-, from the user level) + the number typed here.
            $prefixes = \App\Controllers\Staff::ID_PREFIX;
            $roleNow  = old('role', $user['role'] ?? \App\Models\UserModel::LIBRARIAN);
            $prefix   = $prefixes[$roleNow] ?? 'LS-';
            $number   = (string) old('staff_no', $editing ? preg_replace('/^(LS|HL)-/i', '', $user['id_number']) : '', false);
            $nextNo   = $nextNo ?? [];
            ?>
            <div class="col-md-4">
                <label class="form-label" for="staff_no">Staff ID *</label>
                <div class="input-group">
                    <span class="input-group-text fw-semibold" id="id-prefix"><?= esc($prefix) ?></span>
                    <input class="form-control" id="staff_no" name="staff_no" value="<?= esc($number) ?>" required
                           inputmode="numeric" pattern="[0-9]{1,6}" title="Digits only, e.g. 3 for <?= esc($prefix) ?>0003"
                           placeholder="<?= esc($nextNo[$prefix] ?? '0003') ?>" aria-describedby="id-prefix id-help"
                           data-next="<?= esc(json_encode($nextNo), 'attr') ?>">
                </div>
                <div class="form-text" id="id-help">Used to log in. Type only the number: <strong id="id-preview"><?= esc($prefix . ($number !== '' ? str_pad($number, 4, '0', STR_PAD_LEFT) : ($nextNo[$prefix] ?? ''))) ?></strong></div>
            </div>
            <!-- Name: first name, middle initial (optional), surname, saved as "First M. Surname" (same as students) -->
            <?php [$fn, $mi, $sn, $sx] = split_name((string) ($user['name'] ?? '')); ?>
            <div class="w-100 m-0"></div>   <!-- name on its own row -->
            <div class="col-md-4">
                <label class="form-label" for="first_name">First name *</label>
                <input class="form-control" id="first_name" name="first_name" oninput="this.value=this.value.replace(/[^\p{L} ]/gu,'')" title="Letters and spaces only" value="<?= esc(old('first_name', $fn, false)) ?>" required maxlength="60" autocomplete="given-name" placeholder="e.g. Maria">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="middle_initial">M.I. <span class="text-muted fw-normal small">(optional)</span></label>
                <input class="form-control text-center" id="middle_initial" name="middle_initial" oninput="this.value=this.value.replace(/[^\p{L}]/gu,'')" title="Letters only" value="<?= esc(old('middle_initial', $mi, false)) ?>" maxlength="3" autocomplete="additional-name" placeholder="M" aria-describedby="mi-help">
                <div class="visually-hidden" id="mi-help">Middle initial, optional</div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="surname">Surname *</label>
                <input class="form-control" id="surname" name="surname" oninput="this.value=this.value.replace(/[^\p{L} ]/gu,'')" title="Letters and spaces only" value="<?= esc(old('surname', $sn, false)) ?>" required maxlength="60" autocomplete="family-name" placeholder="e.g. Santos">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="suffix">Suffix <span class="text-muted fw-normal small">(optional)</span></label>
                <select class="form-select" id="suffix" name="suffix" autocomplete="honorific-suffix">
                    <?php $sxNow = old('suffix', $sx); ?>
                    <option value="">None</option>
                    <?php foreach (name_suffixes() as $s): ?><option value="<?= esc($s) ?>" <?= $sxNow === $s ? 'selected' : '' ?>><?= esc($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-7">
                <label class="form-label" for="email">Email *</label>
                <input class="form-control" type="email" id="email" name="email" value="<?= esc(old('email', $user['email'] ?? '', false)) ?>" required maxlength="150">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="phone">Phone</label>
                <input class="form-control" id="phone" name="phone" value="<?= esc(old('phone', preg_replace('/\D/', '', (string) ($user['phone'] ?? '')), false)) ?>"
                       inputmode="numeric" pattern="\d{1,11}" title="Numbers only, at most 11 digits" oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)" placeholder="e.g. 09171234567">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="position">Position / title</label>
                <?php if ($isHead): ?>
                    <div class="fixed-field" id="position" aria-describedby="fixed-help"><i class="bi bi-lock"></i><?= esc($user['position'] ?: role_label($user['role'])) ?></div>
                <?php else: ?>
                    <input class="form-control" id="position" name="position" value="<?= esc(old('position', $user['position'] ?? '', false)) ?>" maxlength="100" placeholder="e.g. Circulation Librarian">
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="role">User level *</label>
                <?php if ($isHead): ?>
                    <!-- A Head Librarian can't be changed to Librarian Staff, so the level is fixed. -->
                    <div class="fixed-field" id="role" aria-describedby="fixed-help"><i class="bi bi-lock"></i><?= esc(role_label($user['role'])) ?></div>
                    <input type="hidden" name="role" value="<?= \App\Models\UserModel::HEAD ?>">
                    <div class="form-text" id="fixed-help">Position and user level are fixed for Head Librarian accounts.</div>
                <?php else: ?>
                    <select class="form-select" id="role" name="role" required>
                        <?php $r = old('role', $user['role'] ?? 'librarian'); foreach (\App\Models\UserModel::STAFF_ROLES as $role): ?>
                            <option value="<?= $role ?>" <?= $r === $role ? 'selected' : '' ?>><?= esc(role_label($role)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Head Librarians can manage staff, settings, credits and inventory.</div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password"><?= $editing ? 'Reset password' : 'Temporary password *' ?></label>
                <!-- Hidden while typing; the eye button shows or hides it -->
                <div class="position-relative">
                    <input class="form-control pe-5" type="password" id="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" data-strength <?= $editing ? 'placeholder="Leave blank to keep current"' : 'required' ?>>
                    <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-1 border-0"
                            onclick="const p=document.getElementById('password');const show=p.type==='password';p.type=show?'text':'password';this.firstElementChild.className='bi bi-'+(show?'eye-slash':'eye');this.setAttribute('aria-label',show?'Hide password':'Show password')"
                            aria-label="Show password" aria-controls="password"><i class="bi bi-eye"></i></button>
                </div>
            </div>
        </div>
        <div class="mt-4 d-flex gap-2">
            <button class="btn btn-nook"><?= $editing ? 'Save changes' : 'Add staff member' ?></button>
            <a class="btn btn-link" href="<?= site_url('staff') ?>">Cancel</a>
        </div>
    </form>
</div>
<script>
    // Staff ID: LS- for Librarian Staff, HL- for Head Librarian; digits only; live preview of the full ID.
    (function () {
        const no = document.getElementById('staff_no'), pre = document.getElementById('id-prefix');
        const preview = document.getElementById('id-preview'), role = document.querySelector('select#role');
        const next = JSON.parse(no.dataset.next || '{}');
        const PREFIX = <?= json_encode($prefixes) ?>;
        function update() {
            const p = role ? (PREFIX[role.value] || 'LS-') : pre.textContent;
            pre.textContent = p;
            if (next[p]) { no.placeholder = next[p]; }
            const digits = no.value.replace(/\D/g, '').slice(0, 6);   // pasting "LS-0003" keeps 0003
            if (digits !== no.value) { no.value = digits; }
            preview.textContent = p + (digits ? digits.padStart(4, '0') : (next[p] || ''));
            no.title = 'Digits only, e.g. 3 for ' + p + '0003';
        }
        no.addEventListener('input', update);
        if (role) { role.addEventListener('change', update); }
        update();
    })();
</script>
<?= $this->endSection() ?>
