<?php

namespace App\Controllers;

use App\Models\UserModel;

/** Staff Management (Head Librarian only): librarian staff and head librarian accounts. */
class Staff extends BaseController
{
    protected UserModel $users;

    public function __construct()
    {
        $this->users = new UserModel();
    }

    public function index()
    {
        $q    = trim((string) $this->request->getGet('q'));
        $rows = $this->users->search(UserModel::STAFF_ROLES, $q)
            ->select('users.*')
            ->select("(SELECT COUNT(*) FROM borrowings b WHERE b.issued_by = users.id) AS issued", false)
            ->findAll();

        return view('staff/index', ['rows' => $rows, 'q' => $q]);
    }

    public function new()
    {
        return view('staff/form', ['user' => null, 'nextNo' => $this->nextNumbers()]);
    }

    /** Staff IDs are "LS-0003" (Librarian Staff) or "HL-0001" (Head Librarian): the prefix follows the user level. */
    public const ID_PREFIX = [UserModel::LIBRARIAN => 'LS-', UserModel::HEAD => 'HL-'];

    /** Next free number per prefix, e.g. ['LS-' => '0003', 'HL-' => '0002'] (suggested in the form). */
    private function nextNumbers(): array
    {
        $next = [];
        foreach (self::ID_PREFIX as $prefix) {
            $max = 0;
            foreach (db_connect()->table('users')->select('id_number')->like('id_number', $prefix, 'after')->get()->getResultArray() as $row) {
                $max = max($max, (int) substr($row['id_number'], strlen($prefix)));
            }
            $next[$prefix] = str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
        }

        return $next;
    }

    /** The full Staff ID built for this request (e.g. "LS-0003"). */
    private string $staffId = '';

    /**
     * The form only sends the number (staff_no); build the full Staff ID from the user level
     * ("3" + Librarian Staff → "LS-0003") and return the posted data with it, for the rules.
     */
    private function composeStaffId(?string $role = null): array
    {
        $role   = $role ?? (string) $this->request->getPost('role');
        $no     = trim((string) $this->request->getPost('staff_no'));
        $prefix = self::ID_PREFIX[$role] ?? 'LS-';
        $id     = preg_match('/^[0-9]{1,6}$/', $no) ? $prefix . str_pad($no, 4, '0', STR_PAD_LEFT) : '';
        $this->staffId = $id;

        return array_merge($this->request->getPost(), ['id_number' => $id]);   // what the rules check
    }

    public function create()
    {
        $post = $this->composeStaffId();
        if (! $this->validateData($post, $this->rules(null))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data             = $this->collect();
        $data['status']   = 'active';
        $data['password'] = (string) $this->request->getPost('password');
        $newId = (int) $this->users->insert($data, true);
        log_activity('staff', 'added', 'Added ' . role_label($data['role']) . ' ' . $data['name'] . ' (' . $data['id_number'] . ')', 'user', $newId);

        return redirect()->to('/staff')->with('success', $data['name'] . ' was added as ' . role_label($data['role']) . '. They log in with Staff ID ' . $data['id_number'] . '.');
    }

    public function edit(int $id)
    {
        $user = $this->staffMember($id);
        if (! $user) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }

        return view('staff/form', ['user' => $user]);
    }

    public function update(int $id)
    {
        $member = $this->staffMember($id);
        if (! $member) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }
        // A Head Librarian stays HL-; otherwise the prefix follows the chosen user level.
        $post = $this->composeStaffId($member['role'] === UserModel::HEAD ? UserModel::HEAD : null);
        if (! $this->validateData($post, $this->rules($id))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $before = $this->users->find($id);
        $data   = $this->collect();

        // A Head Librarian can never be changed to Librarian Staff (promotion the other way is allowed).
        if ($before['role'] === UserModel::HEAD && $data['role'] !== UserModel::HEAD) {
            return redirect()->back()->withInput()->with('error', 'Head Librarian accounts can\'t be changed to Librarian Staff.');
        }
        // A Head Librarian's position is fixed too: keep what is saved.
        if ($before['role'] === UserModel::HEAD) {
            $data['position'] = $before['position'];
        }

        $password = (string) $this->request->getPost('password');
        if ($password !== '') {
            $data['password'] = $password;
        }
        $this->users->update($id, $data);
        log_activity('staff', 'edited', 'Edited staff account ' . $data['name'] . ' (' . $data['id_number'] . ')'
            . ($before['role'] !== $data['role'] ? ' · user level changed to ' . role_label($data['role']) : '')
            . ($password !== '' ? ' · password reset' : ''), 'user', $id);

        return redirect()->to('/staff')->with('success', 'Staff account updated' . ($password !== '' ? ' and password reset.' : '.'));
    }

    public function toggleStatus(int $id)
    {
        $user = $this->staffMember($id);
        if (! $user) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }
        if ($id === $this->me()) {
            return redirect()->back()->with('error', 'You can\'t suspend your own account.');
        }
        if ($user['status'] === 'active' && $this->isLastHead($id)) {
            return redirect()->back()->with('error', 'There must always be at least one active Head Librarian.');
        }

        $new = $user['status'] === 'active' ? 'suspended' : 'active';
        $this->users->update($id, ['status' => $new]);
        log_activity('staff', $new, ($new === 'suspended' ? 'Suspended ' : 'Reactivated ') . 'staff account ' . $user['name'] . ' (' . $user['id_number'] . ')', 'user', $id);

        return redirect()->back()->with('success', $user['name'] . ' is now ' . $new . '.');
    }

    /** Archived staff can't log in and are hidden from lists; the books they issued keep their name. */
    public function archive(int $id)
    {
        $user = $this->staffMember($id);
        if (! $user) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }
        if ($id === $this->me()) {
            return redirect()->back()->with('error', 'You can\'t archive your own account.');
        }
        if ($this->isLastHead($id)) {
            return redirect()->back()->with('error', 'There must always be at least one Head Librarian.');
        }

        $this->users->delete($id);   // soft delete: sets archived_at
        log_activity('archive', 'archived', 'Archived staff account ' . $user['name'] . ' (' . $user['id_number'] . ')', 'user', $id);

        return redirect()->to('/staff')->with('success', $user['name'] . '\'s staff account was archived. You can restore it from the Archive page.');
    }

    private function staffMember(int $id): ?array
    {
        $user = $this->users->find($id);

        return ($user && in_array($user['role'], UserModel::STAFF_ROLES, true)) ? $user : null;
    }

    private function me(): int
    {
        return (int) session()->get('userId');
    }

    /** True when $id is the only active Head Librarian. */
    private function isLastHead(int $id): bool
    {
        $user = $this->users->find($id);
        if (! $user || $user['role'] !== UserModel::HEAD) {
            return false;
        }

        return (new UserModel())->where('role', UserModel::HEAD)->where('status', 'active')->where('id !=', $id)->countAllResults() === 0;
    }

    private function rules(?int $id): array
    {
        $ignore = $id !== null ? ',id,' . $id : '';

        return [
            'staff_no'  => ['label' => 'Staff ID number', 'rules' => 'required|regex_match[/^[0-9]{1,6}$/]', 'errors' => ['required' => 'Enter the Staff ID number, e.g. 3 for LS-0003.', 'regex_match' => 'The Staff ID number may only contain digits (up to 6), e.g. 3 for LS-0003.']],
            'id_number' => ['label' => 'Staff ID', 'rules' => 'permit_empty|is_unique[users.id_number' . $ignore . ']', 'errors' => ['is_unique' => 'That Staff ID is already in use. Try the next number.']],   // empty only when staff_no is invalid (reported above)
            // Name in three parts, same as students; saved together as "First M. Surname".
            'first_name'     => ['label' => 'First name', 'rules' => 'required|max_length[60]|regex_match[/^[\p{L} ]+$/u]', 'errors' => ['regex_match' => 'First name may only contain letters and spaces (no numbers or special characters).']],
            'middle_initial' => ['label' => 'Middle initial', 'rules' => 'permit_empty|regex_match[/^\p{L}{1,2}$/u]', 'errors' => ['regex_match' => 'Middle initial may only be one or two letters (no numbers or special characters).']],
            'surname'        => ['label' => 'Surname', 'rules' => 'required|max_length[60]|regex_match[/^[\p{L} ]+$/u]', 'errors' => ['regex_match' => 'Surname may only contain letters and spaces (no numbers or special characters).']],
            'suffix'         => ['label' => 'Suffix', 'rules' => 'permit_empty|in_list[' . implode(',', name_suffixes()) . ']'],   // Jr., Sr., II…
            'email'     => ['rules' => 'required|valid_email|max_length[150]|is_unique[users.email' . $ignore . ']', 'errors' => ['is_unique' => 'That email is already in use.']],
            'phone'     => phone_rule(),   // digits only
            'position'  => 'permit_empty|max_length[100]',
            'role'      => 'required|in_list[' . implode(',', UserModel::STAFF_ROLES) . ']',
            'password'  => password_rule($id === null),
        ];
    }

    private function collect(): array
    {
        return [
            'id_number' => $this->staffId,   // built from the number + user level (composeStaffId)
            'name'      => join_name((string) $this->request->getPost('first_name'), (string) $this->request->getPost('middle_initial'), (string) $this->request->getPost('surname'), (string) $this->request->getPost('suffix')),
            'email'     => strtolower(trim((string) $this->request->getPost('email'))),
            'phone'     => trim((string) $this->request->getPost('phone')) ?: null,
            'position'  => trim((string) $this->request->getPost('position')) ?: null,
            'role'      => (string) $this->request->getPost('role'),
        ];
    }
}
