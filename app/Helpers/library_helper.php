<?php

/**
 * Library helper: ISBN utilities, credit badges, roles and the role-based menu.
 * Autoloaded for every controller via BaseController.
 */

use App\Models\SettingModel;
use App\Models\UserModel;

if (! function_exists('asset')) {
    /**
     * URL of a file in public/ with "?v=<last modified time>", so browsers load the
     * new version right after a change instead of an old cached copy.
     */
    function asset(string $path): string
    {
        $file = FCPATH . ltrim($path, '/');

        return base_url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
    }
}

if (! function_exists('credit_badge')) {
    /** Pill like "15 credits · Warning" (out of 20), coloured by standing level. */
    function credit_badge(int|string|null $credits, bool $withLabel = true): string
    {
        $credits = (int) $credits;
        $tier    = \App\Libraries\CreditPolicy::tier($credits);

        return '<span class="pill pill-' . $tier['tone'] . '" title="' . esc($tier['explain']) . '">'
            . $credits . ' credit' . ($credits === 1 ? '' : 's') . ($withLabel ? ' · ' . esc($tier['label']) : '') . '</span>';
    }
}

if (! function_exists('pager_info')) {
    /** "Showing 11–20 of 51" for a paginated list. */
    function pager_info(\CodeIgniter\Pager\Pager $pager, string $group = 'default', string $noun = 'entries'): string
    {
        $total = $pager->getTotal($group);
        if ($total === 0) {
            return '';
        }
        $per   = $pager->getPerPage($group);
        $page  = max(1, $pager->getCurrentPage($group));
        $first = ($page - 1) * $per + 1;
        $last  = min($total, $page * $per);

        return 'Showing ' . $first . '–' . $last . ' of ' . $total . ' ' . $noun . ' · page ' . $page . ' of ' . $pager->getPageCount($group);
    }
}

if (! function_exists('course_rules')) {
    /** Validation for the Course / Program drop-down (and its "Other" text box). */
    function course_rules(): array
    {
        $rules = [
            'course' => [
                'label'  => 'Course / Program',
                'rules'  => 'required|in_list[' . implode(',', array_merge(UserModel::COURSES, [UserModel::OTHER_COURSE])) . ']',
                'errors' => ['required' => 'Choose a course / program.', 'in_list' => 'Choose a course from the list, or "Other".'],
            ],
        ];
        if (service('request')->getPost('course') === UserModel::OTHER_COURSE) {
            $rules['course_other'] = [
                'label'  => 'Other course',
                'rules'  => 'required|min_length[2]|max_length[100]',
                'errors' => ['required' => 'Type the course name for "Other".'],
            ];
        }

        return $rules;
    }
}

if (! function_exists('posted_course')) {
    /** The course to save: the chosen option, or the typed text when "Other" was chosen. */
    function posted_course(): string
    {
        $request = service('request');
        $choice  = (string) $request->getPost('course');

        return $choice === UserModel::OTHER_COURSE
            ? trim(preg_replace('/\s+/', ' ', (string) $request->getPost('course_other')) ?? '')
            : $choice;
    }
}

if (! function_exists('apply_course_filter')) {
    /**
     * Library "Course" filter: one of UserModel::COURSES, or "__general" for General reading,
     * which covers books not tied to any course AND books tagged with any other course.
     * Anything else is ignored.
     *
     * @param \CodeIgniter\Model|\CodeIgniter\Database\BaseBuilder $query
     */
    function apply_course_filter($query, string $column, string $course): void
    {
        if ($course === '__general') {
            $query->groupStart()
                ->where($column, null)
                ->orWhere($column, '')
                ->orWhereNotIn($column, UserModel::COURSES)
                ->groupEnd();
        } elseif (in_array($course, UserModel::COURSES, true)) {
            $query->where($column, $course);
        }
    }
}

if (! function_exists('shelf_options')) {
    /**
     * Shelves in use, grouped by section: ['A' => ['A-101', 'A-102'], 'F' => [...]].
     * The section is the part before the dash (A-101 → A).
     */
    function shelf_options(): array
    {
        $rows = db_connect()->query("SELECT DISTINCT shelf_location AS s FROM books WHERE archived_at IS NULL AND shelf_location IS NOT NULL AND shelf_location <> '' ORDER BY shelf_location")->getResultArray();
        $groups = [];
        foreach (array_column($rows, 's') as $shelf) {
            $groups[shelf_section($shelf)][] = $shelf;
        }
        ksort($groups, SORT_NATURAL);

        return $groups;
    }
}

if (! function_exists('shelf_section')) {
    /** "F-604" → "F"; a shelf without a dash is its own section. */
    function shelf_section(string $shelf): string
    {
        return strtoupper(trim(explode('-', $shelf, 2)[0]));
    }
}

if (! function_exists('apply_shelf_filter')) {
    /**
     * Shelf filter: "section:F" = every shelf in section F (F-601, F-602…); anything else = that exact shelf.
     *
     * @param \CodeIgniter\Model|\CodeIgniter\Database\BaseBuilder $query
     */
    function apply_shelf_filter($query, string $column, string $shelf): void
    {
        $shelf = trim($shelf);
        if ($shelf === '') {
            return;
        }
        if (str_starts_with($shelf, 'section:')) {
            $section = substr($shelf, 8);
            $query->groupStart()->where($column, $section)->orLike($column, $section . '-', 'after')->groupEnd();
        } else {
            $query->where($column, $shelf);
        }
    }
}

if (! function_exists('course_options')) {
    /**
     * Courses for book filters and the book form: the four official programs first,
     * then any other course a book is tagged with (A–Z). Students' own courses are not added.
     */
    function course_options(): array
    {
        $tagged = array_column(
            db_connect()->query("SELECT DISTINCT course FROM books WHERE archived_at IS NULL AND course IS NOT NULL AND course <> '' ORDER BY course")->getResultArray(),
            'course'
        );

        return array_values(array_unique(array_merge(UserModel::COURSES, $tagged)));
    }
}

if (! function_exists('student_number_format')) {
    /**
     * Student numbers are typed as 9 digits (YYYYNNNNN) and stored/shown as YYYY-NNNNN.
     * Anything that is not exactly 9 digits is returned unchanged so validation rejects it.
     */
    function student_number_format(string $input): string
    {
        $input = trim($input);

        return preg_match('/^\d{9}$/', $input) ? substr($input, 0, 4) . '-' . substr($input, 4) : $input;
    }
}

if (! function_exists('isbn_normalize')) {
    /** Strip spaces/hyphens and upper-case (so "978-0-13-235088-4" => "9780132350884"). */
    function isbn_normalize(string $isbn): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $isbn) ?? '');
    }
}

if (! function_exists('isbn_is_valid')) {
    /** Validate ISBN-10 or ISBN-13 including the check digit. */
    function isbn_is_valid(string $isbn): bool
    {
        $isbn = isbn_normalize($isbn);

        if (strlen($isbn) === 10) {
            if (! preg_match('/^\d{9}[\dX]$/', $isbn)) {
                return false;
            }
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $digit = $isbn[$i] === 'X' ? 10 : (int) $isbn[$i];
                $sum  += $digit * (10 - $i);
            }

            return $sum % 11 === 0;
        }

        if (strlen($isbn) === 13) {
            if (! ctype_digit($isbn)) {
                return false;
            }
            $sum = 0;
            for ($i = 0; $i < 12; $i++) {
                $sum += (int) $isbn[$i] * ($i % 2 === 0 ? 1 : 3);
            }

            return (10 - ($sum % 10)) % 10 === (int) $isbn[12];
        }

        return false;
    }
}

if (! function_exists('setting')) {
    function setting(string $key): string
    {
        static $model = null;
        $model ??= new SettingModel();

        return $model->value($key);
    }
}

if (! function_exists('current_role')) {
    function current_role(): ?string
    {
        return session()->get('role');
    }
}

if (! function_exists('is_head')) {
    function is_head(): bool
    {
        return current_role() === UserModel::HEAD;
    }
}

if (! function_exists('is_staff')) {
    function is_staff(): bool
    {
        return in_array(current_role(), UserModel::STAFF_ROLES, true);
    }
}

if (! function_exists('role_label')) {
    function role_label(?string $role): string
    {
        return UserModel::roleLabel($role);
    }
}

if (! function_exists('fmt_date')) {
    function fmt_date(?string $value, bool $withTime = false): string
    {
        if (! $value) {
            return '—';
        }

        return date($withTime ? 'M j, Y g:i A' : 'M j, Y', strtotime($value));
    }
}

if (! function_exists('status_badge')) {
    /** Coloured pill for loan, appeal and account statuses. */
    function status_badge(string $status, ?string $dueDate = null): string
    {
        if ($status === 'borrowed' && $dueDate !== null && $dueDate < date('Y-m-d')) {
            $status = 'overdue';
        }

        $map = [
            'borrowed'  => ['info', 'On loan'],
            'overdue'   => ['danger', 'Overdue'],
            'returned'  => ['success', 'Returned'],
            'lost'      => ['dark', 'Lost'],
            'pending'   => ['warning', 'Waiting for review'],
            'approved'  => ['success', 'Approved'],
            'declined'  => ['danger', 'Declined'],
            'active'    => ['success', 'Active'],
            'suspended' => ['danger', 'Suspended'],
        ];
        [$tone, $label] = $map[$status] ?? ['secondary', ucfirst($status)];

        return '<span class="pill pill-' . $tone . '">' . esc($label) . '</span>';
    }
}

if (! function_exists('user_avatar')) {
    /** Round profile badge with the person's initials, in a colour that stays the same for each user. */
    function user_avatar(array $user, string $class = ''): string
    {
        $colors   = ['#7a4a3a', '#4c6488', '#6e7d4e', '#8e3b45', '#9a5530', '#5b4a7a', '#2f6f6a'];
        $words    = preg_split('/\s+/', trim((string) ($user['name'] ?? ''))) ?: [];
        $initials = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
        $color    = $colors[(int) ($user['id'] ?? 0) % count($colors)];

        return '<span class="user-avatar ' . esc($class, 'attr') . '" style="background:' . $color . '" aria-hidden="true">' . esc($initials) . '</span>';
    }
}

if (! function_exists('book_cover_url')) {
    /**
     * Web address of a book's cover image, or null if it has none.
     * Stored as "ol:<cover id>" (Open Library), a full https:// address,
     * or the file name of a cover uploaded into public/uploads/covers.
     *
     * @param string $size S, M or L (Open Library sizes)
     */
    function book_cover_url(?string $cover, string $size = 'M'): ?string
    {
        $cover = trim((string) $cover);
        if ($cover === '') {
            return null;
        }
        if (str_starts_with($cover, 'ol:')) {
            return 'https://covers.openlibrary.org/b/id/' . (int) substr($cover, 3) . '-' . $size . '.jpg';
        }
        if (preg_match('#^https?://#i', $cover)) {
            return $cover;
        }

        return base_url('uploads/covers/' . rawurlencode(basename($cover)));
    }
}

if (! function_exists('book_cover')) {
    /**
     * The book's cover, or a coloured spine with its first letter when there is
     * no cover (or the image can't be loaded).
     *
     * @param string $class extra classes, e.g. "cover-sm" / "cover-lg"
     */
    function book_cover(array $book, string $class = '', string $size = 'M'): string
    {
        $spines = ['#6e7d4e', '#9a5530', '#4c6488', '#8e3b45', '#55342b', '#7a6a3a'];
        $color  = $spines[(int) ($book['book_id'] ?? $book['id'] ?? 0) % count($spines)];
        $letter = esc(mb_substr((string) $book['title'], 0, 1));
        $spine  = '<span class="book-spine ' . esc($class, 'attr') . '" style="background:' . $color . '" aria-hidden="true">' . $letter . '</span>';
        $url    = book_cover_url($book['cover'] ?? null, $size);
        if ($url === null) {
            return $spine;
        }

        // If the picture fails to load, swap in the spine.
        return '<img class="book-cover ' . esc($class, 'attr') . '" src="' . esc($url, 'attr') . '" alt="Cover of ' . esc((string) $book['title'], 'attr') . '" loading="lazy" decoding="async"'
            . ' onerror="this.outerHTML=this.dataset.fallback" data-fallback="' . esc($spine, 'attr') . '">';
    }
}

if (! function_exists('availability_badge')) {
    function availability_badge(int $available, int $total): string
    {
        if ($total <= 0 || $available <= 0) {
            return '<span class="pill pill-danger">Unavailable</span>';
        }
        $tone = $available <= \App\Models\BookModel::LOW_STOCK ? 'warning' : 'success';

        return '<span class="pill pill-' . $tone . '">' . $available . ' of ' . $total . ' available</span>';
    }
}

if (! function_exists('brand_image')) {
    /**
     * URL of a branding image in public/assets/img. Uses your exported
     * PNG/JPG/WEBP if present (e.g. logo.png), otherwise the bundled SVG.
     */
    function brand_image(string $name): string
    {
        foreach (['png', 'webp', 'jpg', 'svg'] as $ext) {
            if (is_file(FCPATH . 'assets/img/' . $name . '.' . $ext)) {
                return base_url('assets/img/' . $name . '.' . $ext);
            }
        }

        return base_url('assets/img/' . $name . '.svg');
    }
}

if (! function_exists('log_activity')) {
    /**
     * Record an action in the audit trail (Book & Return → Activity Log).
     * $userId defaults to the logged-in user; pass 0 for actions the system did on its own.
     */
    function log_activity(string $category, string $action, string $description, ?string $subjectType = null, ?int $subjectId = null, ?int $userId = null): void
    {
        $userId ??= session()->get('userId') ? (int) session()->get('userId') : null;

        (new \App\Models\ActivityLogModel())->insert([
            'user_id'      => $userId ?: null,
            'category'     => $category,
            'action'       => $action,
            'description'  => mb_substr($description, 0, 255),
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'ip_address'   => is_cli() ? null : service('request')->getIPAddress(),
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
    }
}

if (! function_exists('nav_items')) {
    /**
     * Sidebar menu for each user level: [label, bootstrap-icon, path, other paths that belong to it].
     * Books, Borrowing & Returning and Inventory are one module ("Book & Return") with tabs.
     */
    function nav_items(?string $role): array
    {
        $collection = ['books', 'circulation', 'inventory', 'categories', 'activity'];

        return match ($role) {
            UserModel::HEAD => [
                ['Dashboard', 'speedometer2', 'dashboard'],
                ['Library', 'book', 'library', $collection],
                ['User Management', 'people', 'members', ['members', 'staff', 'archive']],
                ['Credit Management', 'shield-exclamation', 'credits'],
                ['Reports & Analytics', 'bar-chart-line', 'reports'],
                ['System Settings', 'gear', 'settings'],
            ],
            UserModel::LIBRARIAN => [
                ['Dashboard', 'speedometer2', 'dashboard'],
                ['Library', 'book', 'library', $collection],
                ['User Registration', 'person-plus', 'members'],
                ['Credit Management', 'shield-exclamation', 'credits'],
                ['Reports', 'file-earmark-bar-graph', 'reports'],
            ],
            UserModel::STUDENT => [
                ['Dashboard', 'speedometer2', 'dashboard'],
                ['Browse Books', 'search', 'catalog'],
                ['My Loans', 'journal-bookmark', 'my/loans'],
                ['My Credits', 'shield-check', 'my/credits'],
            ],
            default => [],
        };
    }
}

if (! function_exists('module_title')) {
    /** The role-specific name of a module (e.g. "credits" => "Credit Records" for staff). */
    function module_title(string $path): string
    {
        foreach (nav_items(current_role()) as $item) {
            if ($item[2] === $path || in_array($path, $item[3] ?? [], true)) {
                return $item[0];
            }
        }

        return ucfirst($path);
    }
}

if (! function_exists('password_rule')) {
    /**
     * Password policy: at least 8 characters with a capital letter, a number and a special character.
     * Used by My Account (change password) and when registering students and staff.
     */
    function password_rule(bool $required = true): array
    {
        return [
            'rules'  => [$required ? 'required' : 'permit_empty', 'max_length[72]', 'regex_match[/^(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}$/]'],
            'errors' => ['regex_match' => PASSWORD_POLICY],
        ];
    }
}

if (! defined('PASSWORD_POLICY')) {
    define('PASSWORD_POLICY', 'The password needs at least 8 characters, including a capital letter, a number and a special character (e.g. ! @ # $).');
}

if (! function_exists('mark_seen')) {
    /** A student opened My Loans / My Credits: remember when (users.loans_seen_at / credits_seen_at). */
    function mark_seen(string $column): void
    {
        if (! in_array($column, ['loans_seen_at', 'credits_seen_at'], true) || ! session()->get('userId')) {
            return;
        }
        db_connect()->table('users')->where('id', (int) session()->get('userId'))->update([$column => date('Y-m-d H:i:s')]);
    }
}

if (! function_exists('student_nav_counts')) {
    /**
     * Sidebar counts for a student, in the same shape as the staff ones: [path => [count, noun]].
     *   My Loans:   books due today or overdue + borrow / return requests answered since they last looked
     *   My Credits: credits deducted + appeals answered since they last looked
     */
    function student_nav_counts(int $userId): array
    {
        $db   = db_connect();
        $user = $db->table('users')->select('loans_seen_at, credits_seen_at')->where('id', $userId)->get()->getRowArray();
        if (! $user) {
            return [];
        }
        $loansSeen   = $user['loans_seen_at'] ?? '1970-01-01';
        $creditsSeen = $user['credits_seen_at'] ?? '1970-01-01';

        $due = $db->table('borrowings')->where('user_id', $userId)->where('status', 'borrowed')
            ->where('due_date <=', date('Y-m-d'))->countAllResults();
        $answered = $db->table('book_requests')->where('user_id', $userId)->whereIn('status', ['approved', 'declined'])
            ->where('handled_at >', $loansSeen)->countAllResults();
        $appeals = $db->table('credit_appeals')->where('user_id', $userId)->whereIn('status', ['approved', 'declined'])
            ->where('handled_at >', $creditsSeen)->countAllResults();
        $deducted = $db->table('credit_logs')->where('user_id', $userId)->where('change <', 0)
            ->where('created_at >', $creditsSeen)->countAllResults();

        return [
            'my/loans'   => [$due + $answered, 'loan update'],   // e.g. "2 loan updates"
            'my/credits' => [$appeals + $deducted, 'credit update'],
        ];
    }
}

if (! function_exists('join_name')) {
    /** First name + middle initial + surname → "Juan M. dela Cruz" (stored in users.name). */
    function join_name(string $first, string $middle, string $surname, string $suffix = ''): string
    {
        $clean  = static fn (string $s): string => trim(preg_replace('/\s+/', ' ', $s));
        $mi     = strtoupper(rtrim($clean($middle), '.'));
        $suffix = in_array($suffix, name_suffixes(), true) ? $suffix : '';

        return implode(' ', array_filter([$clean($first), $mi !== '' ? $mi . '.' : '', $clean($surname), $suffix]));
    }
}

if (! function_exists('name_suffixes')) {
    /** Name suffixes offered when registering students and staff ("Juan M. dela Cruz Jr."). */
    function name_suffixes(): array
    {
        return ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];
    }
}

if (! function_exists('split_name')) {
    /**
     * A stored full name → ['first', 'middle', 'surname', 'suffix'] for the edit form.
     * "Josh Henrick M. Hernandez" → Josh Henrick / M / Hernandez / ''; "Juan dela Cruz Jr." → Juan / '' / dela Cruz / Jr.
     */
    function split_name(string $name): array
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        // Suffix: a last word like "Jr.", "Sr", "III" (only when there is still a first name and surname before it).
        $suffix = '';
        if (count($words) > 2) {
            $last = rtrim((string) end($words), ',');
            foreach (name_suffixes() as $s) {
                if (strcasecmp(rtrim($last, '.'), rtrim($s, '.')) === 0) {
                    $suffix = $s;
                    array_pop($words);
                    break;
                }
            }
            $words[count($words) - 1] = rtrim((string) end($words), ',');   // "Cruz, Jr." → "Cruz"
        }
        if (count($words) < 2) {
            return [$words[0] ?? '', '', '', $suffix];
        }
        // Surname: the last word plus particles before it (dela Cruz, de los Santos, San Juan, van der Berg…).
        $particles = ['de', 'dela', 'del', 'della', 'delos', 'los', 'las', 'la', 'da', 'di', 'do', 'dos', 'das', 'san', 'santa', 'sta.', 'sto.', 'van', 'von', 'der', 'den', 'mc', 'y'];
        $surname   = [array_pop($words)];
        while (count($words) > 1 && in_array(strtolower(end($words)), $particles, true)) {
            array_unshift($surname, array_pop($words));
        }
        // Middle initial: a single letter (with or without a dot) right before the surname.
        $middle = '';
        if (count($words) > 1 && preg_match('/^[A-Za-z]{1,2}\.?$/', end($words))) {
            $middle = rtrim(array_pop($words), '.');
        }

        return [implode(' ', $words), $middle, implode(' ', $surname), $suffix];
    }
}

if (! function_exists('phone_rule')) {
    /** Phone numbers: optional, numbers only (no spaces, dashes or letters), at most 11 digits (e.g. 09171234567). */
    function phone_rule(): array
    {
        return [
            'label'  => 'Phone',
            'rules'  => 'permit_empty|regex_match[/^[0-9]{1,11}$/]',
            'errors' => ['regex_match' => 'The phone number may only contain numbers (no spaces, dashes or letters), at most 11 digits.'],
        ];
    }
}
