<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Contact;
use App\Models\Setting;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use App\Services\CustomFieldService;
use App\Services\Pos\ContactPush;
use App\Support\Sql;

use Inertia\Inertia;

class ContactController extends Controller
{

    public function getContacts($type, $filters){
        $perPage = $filters['per_page'] ?? 100;
        $results = $this->contactsQuery($type, $filters)
            ->select('id', 'name','phone','email','address', 'balance','loyalty_points','created_at','type', 'whatsapp', 'meta_data')
            ->paginate($perPage);
        $results->appends($filters);
        return $results;
    }

    /**
     * The contacts of one type, narrowed by the search box.
     *
     * Shared by the list and by the balance total above it, so the total
     * always covers everything the search matches, not just one page.
     */
    private function contactsQuery(string $type, array $filters): Builder
    {
        $query = Contact::query()->where('id', '!=', '1');

        if (!empty($filters['search_query'])) {
            $searchTerm = $filters['search_query'];

            $query->where(function (Builder $query) use ($searchTerm) {
                Sql::whereLike($query, 'name', $searchTerm);
                Sql::whereLike($query, 'phone', $searchTerm, 'or');
                Sql::whereLike($query, 'email', $searchTerm, 'or');
                Sql::whereLike($query, 'address', $searchTerm, 'or');
            });
        }

        // Apply the scope based on the type
        if ($type === 'customer') {
            $query->customers();
        } elseif ($type === 'vendor') {
            $query->vendors(); // Assuming you have a vendors scope
        }

        return $query;
    }

    public function index(Request $request, $type)
    {
        $filters = $request->only(['search_query', 'per_page']);

        $contacts = $this->getContacts($type, $filters);

        // The total over the whole filtered set, not only the rows on screen.
        $totalBalance = (float) $this->contactsQuery($type, $filters)->sum('balance');

        $stores = Store::select('id', 'name')->get();

        // Parsed misc settings so the mobile catalog can honour
        // Settings > Misc (e.g. `enable_free_quantity`).
        $miscSettings = Setting::where('meta_key', 'misc_settings')->first();
        $miscSettings = $miscSettings ? json_decode($miscSettings->meta_value, true) : [];

        // Render the Inertia view with the collections data
        return Inertia::render('Contact/Contact', [
            'contacts' => $contacts,
            'total_balance' => $totalBalance,
            'stores'=>$stores,
            'type' =>$type,
            'pageLabel'=>$type.'s',
            'misc_settings' => $miscSettings,
        ]);
    }

    public function store(Request $request)
    {
        $data = array_merge(
            $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'nullable|email|max:255',
                'phone' => 'nullable|string|max:15',
                'whatsapp' => 'nullable|string|max:15',
                'address' => 'nullable|string|max:255',
                'type' => 'required|string|in:customer,vendor', // Only allow specific types
            ]),
            ['balance' => 0] // Append 'balance' manually with a default value of 0
        );

        $customFieldValues = CustomFieldService::validateRequest($request, $data['type']);

        if ($customFieldValues !== null) {
            $data['meta_data'] = CustomFieldService::mergeMetaData(null, $customFieldValues);
        }

        // A counter creates its own customers while the master cannot be reached.
        // Such a contact keeps an id of its own - the ids of the master stay
        // the master's - and a sync id, so the master can recognise it. The
        // contact model gives it both.
        $contact = new Contact($data);

        $contact->save();

        // The customer goes to the master at once: the shop should not have
        // to wait for the next round to see a customer it has just taken.
        ContactPush::start();

        // Return a success response
        return response()->json([
            'status' => 'success',
            'message' => 'Contact created successfully',
            'data' => $contact
        ], 201);
    }

    public function update(Request $request, $id)
    {
        // Find the contact by ID or fail with a 404
        $contact = Contact::findOrFail($id);

        // Validate and update the contact in one step
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:15',
            'whatsapp' => 'nullable|string|max:15',
            'address' => 'nullable|string|max:255',
            'type' => 'required|string|in:customer,vendor',
        ]);

        $customFieldValues = CustomFieldService::validateRequest($request, $validated['type']);

        if ($customFieldValues !== null) {
            $validated['meta_data'] = CustomFieldService::mergeMetaData(
                $contact->meta_data,
                $customFieldValues
            );
        }

        $contact->update($validated);

        // The change goes to the master at once: the shop should not have to
        // wait for the next round to see a customer it has just changed.
        ContactPush::start();

        // Return a success response
        return response()->json([
            'status' => 'success',
            'message' => 'Contact updated successfully',
            'data' => $contact
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        // Find the contact by ID or fail with a 404
        $contact = Contact::findOrFail($id);

        // Check if contact has any sales
        $salesCount = \App\Models\Sale::where('contact_id', $id)->count();
        if ($salesCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Cannot delete this contact. There are {$salesCount} sales associated with this contact."
            ], 422);
        }

        // Check if contact has any purchases
        $purchasesCount = \App\Models\Purchase::where('contact_id', $id)->count();
        if ($purchasesCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Cannot delete this contact. There are {$purchasesCount} purchases associated with this contact."
            ], 422);
        }

        // Outstanding balance would disappear with the contact.
        if ((float) $contact->balance != 0.0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot delete this contact while it has an outstanding balance.'
            ], 422);
        }

        // Other records still point at this contact; deleting it would orphan
        // payments, cash movements or quotations.
        $hasHistory = \App\Models\Transaction::where('contact_id', $id)->exists()
            || \App\Models\PurchaseTransaction::where('contact_id', $id)->exists()
            || \App\Models\CashLog::where('contact_id', $id)->exists()
            || \App\Models\Quotation::where('contact_id', $id)->exists();

        if ($hasHistory) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot delete this contact. It has payments, cash movements or quotations linked to it.'
            ], 422);
        }

        // Delete the contact
        $contact->delete();

        // Return a success response
        return response()->json([
            'status' => 'success',
            'message' => 'Contact deleted successfully'
        ], 200);
    }
}
