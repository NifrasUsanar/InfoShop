<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Expense;
use App\Models\Store;
use App\Services\CustomFieldService;
use App\Support\Sql;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    public function getExpenses($filters){
        $query = Expense::query();
        $query= $query->orderBy('id', 'desc');
        
        if(isset($filters['start_date']) && isset($filters['end_date'])){
            $query->whereBetween('expense_date', [$filters['start_date'], $filters['end_date']]);
        }

        if (!empty($filters['search_query'])) {
            Sql::whereLike($query, 'description', $filters['search_query']);
        }

        $results = $query->paginate(25);
        $results->appends($filters);
        return $results;
    }

    public function index(Request $request){
        $filters = $request->only(['start_date', 'end_date', 'search_query']);
        $stores = Store::select('id', 'name')->get();
        $expenses = $this->getExpenses($filters);

        return Inertia::render('Expense/Expense', [
            'expenses' => $expenses,
            'stores'=>$stores,
            'pageLabel'=>'Expenses',
        ]);
    }

    public function store(Request $request){
        $customFieldValues = CustomFieldService::validateRequest($request, 'expense');

        $expense = new Expense();
        $expense->description = $request->description;
        $expense->amount = $request->amount;
        $expense->expense_date = $request->expense_date;
        $expense->store_id = $request->store_id;
        $expense->source = $request->source;
        $expense->meta_data = $customFieldValues !== null
            ? CustomFieldService::mergeMetaData(null, $customFieldValues)
            : null;
        $expense->save();

        return response()->json([
            'message'=>"Expense added successfully",
        ], 200);
    }

    public function delete($id)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $expense = Expense::find($id);

        if (!$expense) {
            return response()->json(['message' => 'Expense not found'], 404);
        }

        // The Expense model's deleted event removes the drawer CashLog; keep
        // both in one transaction so a failure cannot leave a half-deleted pair.
        DB::transaction(function () use ($expense) {
            $expense->delete();
        });

        return response()->json(['message' => 'Expense deleted successfully'], 200);
    }
}
