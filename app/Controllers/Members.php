<?php

namespace App\Controllers;

use App\Models\BorrowingModel;
use App\Models\CreditLogModel;
use App\Models\UserModel;

/**
 * Student accounts.
 * Head Librarian: "User Management" (register, edit, suspend, reset password, archive).
 * Librarian Staff: "User Registration" (register and look up students).
 */
class Members extends BaseController
{
    protected UserModel $users;

    public function __construct()
    {
        $this->users = new UserModel();
    }

    public function index()
    {
        $q      = trim((string) $this->request->getGet('q'));
        $status = (string) $this->request->getGet('status');

        $rows = $this->users->search([UserModel::STUDENT], $q, $status)
            ->select('users.*')
            ->select("(SELECT COUNT(*) FROM borrowings b WHERE b.user_id = users.id AND b.status = 'borrowed') AS loans", false)
            ->paginate(15);

        return view('members/index', ['rows' => $rows, 'pager' => $this->users->pager, 'q' => $q, 'status' => $status]);
    }

    public function show(int $id)
    {
        $user = $this->student($id);
        if (! $user) {
            return redirect()->to('/members')->with('error', 'Student not found.');
        }

        return view('members/show', [
            'user'         => $user,
            'loans'        => (new BorrowingModel())->filtered(['status' => 'all', 'user_id' => $id])->findAll(20),
            'creditLog'    => (new CreditLogModel())->filtered(['user_id' => $id])->findAll(20),
        ]);
    }

    public function new()
    {
        return view('members/form', ['user' => null]);
    }

    public function create()
    {
        if (! $this->validateData($this->posted(), $this->rules(null))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data             = $this->collect();
        $data['role']     = UserModel::STUDENT;
        $data['status']   = 'active';
        $data['password'] = (string) $this->request->getPost('password');
        $id               = (int) $this->users->insert($data, true);
        log_activity('user', 'registered', 'Registered student ' . $data['name'] . ' (' . $data['id_number'] . ')', 'user', $id);

        return redirect()->to('/members/' . $id)->with('success', $data['name'] . ' is registered. They can log in with student number ' . $data['id_number'] . '.');
    }

    public function edit(int $id)
    {
        $user = $this->student($id);
        if (! $user) {
            return redirect()->to('/members')->with('error', 'Student not found.');
        }

        return view('members/form', ['user' => $user]);
    }

    public function update(int $id)
    {
        if (! $this->student($id)) {
            return redirect()->to('/members')->with('error', 'Student not found.');
        }
        if (! $this->validateData($this->posted(), $this->rules($id))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data     = $this->collect();
        $password = (string) $this->request->getPost('password');
        if ($password !== '') {
            $data['password'] = $password;
        }
        $this->users->update($id, $data);
        log_activity('user', $password !== '' ? 'password_reset' : 'edited', ($password !== '' ? 'Edited and reset the password of ' : 'Edited the details of ')
            . $data['name'] . ' (' . $data['id_number'] . ')', 'user', $id);

        return redirect()->to('/members/' . $id)->with('success', 'Student details saved' . ($password !== '' ? ' and password reset.' : '.'));
    }

    public function toggleStatus(int $id)
    {
        $user = $this->student($id);
        if (! $user) {
            return redirect()->to('/members')->with('error', 'Student not found.');
        }
        $new = $user['status'] === 'active' ? 'suspended' : 'active';
        $this->users->update($id, ['status' => $new]);
        log_activity('user', $new, ($new === 'suspended' ? 'Suspended ' : 'Reactivated ') . 'student ' . $user['name'] . ' (' . $user['id_number'] . ')', 'user', $id);

        return redirect()->back()->with('success', $user['name'] . ' is now ' . $new . '.');
    }

    /** Archived students can't log in and are hidden from lists; their records are kept. */
    public function archive(int $id)
    {
        $user = $this->student($id);
        if (! $user) {
            return redirect()->to('/members')->with('error', 'Student not found.');
        }
        if ((new BorrowingModel())->where('user_id', $id)->where('status', 'borrowed')->countAllResults() > 0) {
            return redirect()->back()->with('error', $user['name'] . ' still has books on loan. Archive the account once they are returned.');
        }

        $this->users->delete($id);   // soft delete: sets archived_at
        log_activity('archive', 'archived', 'Archived student account ' . $user['name'] . ' (' . $user['id_number'] . ')', 'user', $id);

        return redirect()->to('/members')->with('success', $user['name'] . '\'s account was archived. You can restore it from the Archive page.');
    }

    private function student(int $id): ?array
    {
        $user = $this->users->find($id);

        return ($user && $user['role'] === UserModel::STUDENT) ? $user : null;
    }

    private function rules(?int $id): array
    {
        $ignore = $id !== null ? ',id,' . $id : '';

        return [
            // Typed as 9 digits (YYYYNNNNN); checked after formatting to YYYY-NNNNN.
            'id_number'  => ['label' => 'Student number', 'rules' => 'required|regex_match[/^\d{4}-\d{5}$/]|is_unique[users.id_number' . $ignore . ']', 'errors' => ['is_unique' => 'That student number is already registered.', 'regex_match' => 'Student number must be 9 digits only (year + 5 digits), e.g. 202400123.']],
            // Name in three parts; saved together as "First M. Surname".
            'first_name'     => ['label' => 'First name', 'rules' => 'required|max_length[60]|regex_match[/^[\p{L} ]+$/u]', 'errors' => ['regex_match' => 'First name may only contain letters and spaces (no numbers or special characters).']],
            'middle_initial' => ['label' => 'Middle initial', 'rules' => 'permit_empty|regex_match[/^\p{L}{1,2}$/u]', 'errors' => ['regex_match' => 'Middle initial may only be one or two letters (no numbers or special characters).']],
            'surname'        => ['label' => 'Surname', 'rules' => 'required|max_length[60]|regex_match[/^[\p{L} ]+$/u]', 'errors' => ['regex_match' => 'Surname may only contain letters and spaces (no numbers or special characters).']],
            'suffix'         => ['label' => 'Suffix', 'rules' => 'permit_empty|in_list[' . implode(',', name_suffixes()) . ']'],   // Jr., Sr., II…
            'email'      => ['rules' => 'required|valid_email|max_length[150]|is_unique[users.email' . $ignore . ']', 'errors' => ['is_unique' => 'That email is already registered.']],
            'phone'      => phone_rule(),   // digits only
            ...course_rules(),           // drop-down + "Other" text box
            'year_level' => $id === null ? 'required|in_list[1st Year,2nd Year,3rd Year,4th Year,5th Year]' : 'required|max_length[20]',
            'password'   => password_rule($id === null),
        ];
    }

    /** The posted form with the student number turned into YYYY-NNNNN for validation. */
    private function posted(): array
    {
        $post              = $this->request->getPost();
        $raw               = trim((string) ($post['id_number'] ?? ''));
        // Only 9 plain digits are accepted; anything else (dashes, letters) must fail the format rule.
        $post['id_number'] = ($raw === '' || preg_match('/^\d{9}$/', $raw)) ? student_number_format($raw) : '#' . $raw;

        return $post;
    }

    private function collect(): array
    {
        return [
            'id_number'  => student_number_format((string) $this->request->getPost('id_number')),
            'name'       => join_name((string) $this->request->getPost('first_name'), (string) $this->request->getPost('middle_initial'), (string) $this->request->getPost('surname'), (string) $this->request->getPost('suffix')),
            'email'      => strtolower(trim((string) $this->request->getPost('email'))),
            'phone'      => trim((string) $this->request->getPost('phone')) ?: null,
            'course'     => posted_course(),
            'year_level' => (string) $this->request->getPost('year_level'),
        ];
    }
}
