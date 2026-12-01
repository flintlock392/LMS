<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    public const HEAD      = 'head_librarian';
    public const LIBRARIAN = 'librarian';
    public const STUDENT   = 'student';

    public const ROLES       = [self::HEAD, self::LIBRARIAN, self::STUDENT];
    public const STAFF_ROLES = [self::HEAD, self::LIBRARIAN];

    /** Courses offered in the "Course / Program" drop-down. Anything else is typed in via "Other". */
    public const COURSES = [
        'Bachelor of Science in Information Technology',
        'Bachelor of Science in Computer Science',
        'Bachelor of Science in Education',
        'Bachelor of Science in Hospitality Management',
    ];
    public const OTHER_COURSE = '__other';

    public const ROLE_LABELS = [
        self::HEAD      => 'Head Librarian',
        self::LIBRARIAN => 'Librarian Staff',
        self::STUDENT   => 'Student',
    ];

    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'id_number', 'name', 'email', 'phone', 'password', 'role', 'status', 'credits',
        'course', 'year_level', 'position', 'last_login_at',
    ];
    protected $useTimestamps = true;

    // "Archive" instead of delete: archived rows get archived_at and are left out of every query.
    protected $useSoftDeletes = true;
    protected $deletedField   = 'archived_at';

    protected $beforeInsert = ['hashPassword'];
    protected $beforeUpdate = ['hashPassword'];

    /** Hash the password when one is supplied; leave it untouched on updates that omit it. */
    protected function hashPassword(array $data): array
    {
        if (! isset($data['data']['password']) || $data['data']['password'] === '') {
            unset($data['data']['password']);

            return $data;
        }

        $data['data']['password'] = password_hash($data['data']['password'], PASSWORD_DEFAULT);

        return $data;
    }

    /** Find by Student/Staff ID number, or by email as a fallback. */
    /**
     * Sign-in is by ID number only (student number or Staff ID), never by email.
     * Dashes and spaces are optional: "202400123" = "2024-00123", "HL0001" = "HL-0001".
     */
    public function findByLogin(string $login): ?array
    {
        $clean = strtoupper(preg_replace('/[\s-]+/', '', trim($login)) ?? '');
        if ($clean === '' || ! preg_match('/^[A-Z0-9]{1,30}$/', $clean)) {
            return null;   // empty, an email address, or other characters
        }

        // Compare with the saved ID's dashes removed; an exact match wins if two IDs ever look alike.
        $plain = 'REPLACE(UPPER(id_number), ' . $this->db->escape('-') . ', ' . $this->db->escape('') . ')';

        return $this->where($plain . ' = ' . $this->db->escape($clean), null, false)
            ->orderBy('id_number = ' . $this->db->escape(strtoupper(trim($login))), 'DESC', false)
            ->first();
    }

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', strtolower(trim($email)))->first();
    }

    /** Filtered list for the user / staff management screens. */
    public function search(array $roles, string $q = '', string $status = ''): self
    {
        $this->whereIn('role', $roles);

        if ($q !== '') {
            $this->groupStart()
                ->like('name', $q)
                ->orLike('id_number', $q)
                ->orLike('email', $q)
                ->orLike('course', $q)
                ->groupEnd();
        }
        if (in_array($status, ['active', 'suspended'], true)) {
            $this->where('status', $status);
        }

        // Suspended accounts first so they are easy to spot, then A–Z.
        return $this->orderBy("(status = 'suspended')", 'DESC', false)->orderBy('name', 'ASC');
    }

    /** Active students for the circulation drop-downs. */
    public function activeBorrowers(): array
    {
        return $this->select('id, id_number, name, course, year_level, credits')
            ->select("(SELECT COUNT(*) FROM borrowings b WHERE b.user_id = users.id AND b.status = 'borrowed') AS on_loan", false)
            ->where('status', 'active')
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    public static function roleLabel(?string $role): string
    {
        return self::ROLE_LABELS[$role] ?? ucfirst((string) $role);
    }
}
