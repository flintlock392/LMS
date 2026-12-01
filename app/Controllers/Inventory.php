<?php

namespace App\Controllers;

use App\Libraries\Circulation as CirculationService;
use App\Models\BookModel;
use App\Models\InventoryLogModel;
use RuntimeException;

/**
 * Update Stock: the Head Librarian and Librarian Staff can add or remove copies
 * (each change needs a reason and is recorded in the stock history and Activity Log).
 */
class Inventory extends BaseController
{
    public function adjust()
    {
        $direction = (string) $this->request->getPost('direction');
        $qty       = (int) $this->request->getPost('quantity');
        $reason    = (string) $this->request->getPost('reason');

        $valid = $direction === 'add' ? InventoryLogModel::ADD_REASONS : InventoryLogModel::REMOVE_REASONS;
        if (! array_key_exists($reason, $valid + ['correction' => ''])) {
            return redirect()->back()->withInput()->with('error', 'Choose a reason for the change.');
        }
        if ($qty < 1 || $qty > BookModel::MAX_COPIES) {
            return redirect()->back()->withInput()->with('error', 'Enter a quantity between 1 and ' . BookModel::MAX_COPIES . '.');
        }

        try {
            $new = (new CirculationService())->adjustStock(
                (int) $this->request->getPost('book_id'),
                $direction === 'add' ? $qty : -$qty,
                $reason,
                (int) session()->get('userId'),
                trim((string) $this->request->getPost('notes'))
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->to('/library?tab=collections')->with('success', 'Inventory updated. The title now has ' . $new . ' cop' . ($new === 1 ? 'y' : 'ies') . '.');
    }
}
