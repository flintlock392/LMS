<?php

namespace App\Controllers;

use App\Libraries\Circulation as CirculationService;
use App\Models\ActivityLogModel;
use App\Models\BookModel;
use App\Models\BorrowingModel;
use App\Models\UserModel;
use RuntimeException;

/** Issue and return actions used by the Library page (Head Librarian and Librarian Staff). */
class Circulation extends BaseController
{
    /**
     * Issue a book (Head Librarian and Librarian Staff) — or several at once, up to what the
     * student may still borrow. Each book is checked on its own (shelf, credits, loan limit);
     * if one can't be issued, the others still are and the message says why.
     */
    public function issue()
    {
        $userId  = (int) $this->request->getPost('user_id');
        $bookIds = array_values(array_unique(array_filter(array_map('intval', array_merge(
            (array) $this->request->getPost('book_ids'),
            [$this->request->getPost('book_id')]   // a single book (older form)
        )))));
        if (! $userId || ! $bookIds) {
            return redirect()->back()->withInput()->with('error', 'Choose a student and at least one book.');
        }

        $service = new CirculationService();
        $loans   = new BorrowingModel();
        $issued  = $problems = [];
        foreach ($bookIds as $bookId) {
            try {
                $issued[] = $loans->detailed()->where('borrowings.id', $service->checkout($bookId, $userId, (int) session()->get('userId')))->first();
            } catch (RuntimeException $e) {
                $title      = (new \App\Models\BookModel())->find($bookId)['title'] ?? 'Book #' . $bookId;
                $problems[] = '"' . $title . '": ' . $e->getMessage();
            }
        }

        if (! $issued) {
            return redirect()->back()->withInput()->with('error', implode(' ', $problems));
        }
        $titles   = array_map(static fn ($l) => '"' . $l['title'] . '"', $issued);
        $redirect = redirect()->to('/library?tab=borrowed')->with('success', (count($issued) === 1 ? $titles[0] : count($issued) . ' books (' . implode(', ', $titles) . ')')
            . ' issued to ' . $issued[0]['borrower_name'] . '. Due back ' . fmt_date($issued[0]['due_date']) . '.');

        return $problems ? $redirect->with('error', 'Not issued: ' . implode(' ', $problems)) : $redirect;
    }

    public function receive(int $id)
    {
        $condition = (string) $this->request->getPost('condition');
        $extra     = $this->request->getPost('damage_credits');
        $extra     = ($extra === null || $extra === '') ? null : max(0, min(20, (int) $extra));

        try {
            $message = (new CirculationService())->checkin($id, (int) session()->get('userId'), $condition, $extra, trim((string) $this->request->getPost('notes')));
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $message);
    }
}
