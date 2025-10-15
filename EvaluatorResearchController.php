<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FacultyResearch;
use App\Models\Syllabus;
use App\Models\Exam;

class EvaluatorResearchController extends Controller
{
    /**
     * Display a listing of research submissions for evaluator review
     */
    public function index(Request $request)
    {
        $query = FacultyResearch::with('user');

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'LIKE', "%{$search}%")
                  ->orWhere('author', 'LIKE', "%{$search}%")
                  ->orWhere('research_area', 'LIKE', "%{$search}%")
                  ->orWhere('abstract', 'LIKE', "%{$search}%")
                  ->orWhere('keyword', 'LIKE', "%{$search}%")
                  ->orWhere('publication_year', 'LIKE', "%{$search}%")
                  ->orWhereHas('user', function ($userQuery) use ($search) {
                      $userQuery->where('name', 'LIKE', "%{$search}%");
                  });
            });
        }

        $researches = $query->orderBy('created_at', 'desc')->get();

        // Pending counts for nav badges (Pending only)
        $pendingResearchCount = FacultyResearch::where('status', 'Pending')->count();
        $pendingSyllabusCount = Syllabus::where('status', 'Pending')->count();
        $pendingExamCount     = Exam::where('status', 'Pending')->count();
        
        return view('evaluator-research', compact(
            'researches',
            'pendingResearchCount',
            'pendingSyllabusCount',
            'pendingExamCount'
        ));
    }

    /**
     * Update the status and evaluator comment for a research submission
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:Pending,Approved,Returned',
            'evaluator_comment' => 'nullable|string|max:2000',
        ]);

        // Additional validation: if status is "Returned", comment is required
        if ($request->status === 'Returned' && empty(trim($request->evaluator_comment))) {
            return redirect()
                ->back()
                ->with('error', 'Please add a comment explaining why this research is being returned.')
                ->withInput();
        }

        $research = FacultyResearch::findOrFail($id);
        
        // Update status
        $research->status = $request->status;
        
        // Update evaluator comment
        $research->evaluator_comment = $request->evaluator_comment;

        // Save the changes
        $research->save();

        // Determine success message based on status
        $statusMessages = [
            'Approved' => 'Research has been approved successfully.',
            'Returned' => 'Research has been returned for revision. Faculty will be notified.',
            'Pending' => 'Research status updated to pending review.',
        ];

        $successMessage = $statusMessages[$request->status] ?? 'Research status updated successfully.';
        $view = $request->query('view', 'pending');

        return redirect()
            ->route('evaluator.research', ['view' => $view])
            ->with('success', $successMessage);
    }

    /**
     * Add or update only the evaluator comment (legacy support)
     */
    public function comment(Request $request, $id)
    {
        $request->validate([
            'evaluator_comment' => 'required|string|max:2000',
        ]);

        $research = FacultyResearch::findOrFail($id);
        $research->evaluator_comment = $request->evaluator_comment;
        $research->save();

        return redirect()
            ->route('evaluator.research', ['view' => request('view', 'pending')])
            ->with('success', 'Evaluator comment saved successfully.');
    }

    /**
     * Delete a research submission (for approved research only)
     */
    public function destroy($id)
    {
        $research = FacultyResearch::findOrFail($id);

        // Optional: Only allow deletion of approved research
        if ($research->status !== 'Approved') {
            return redirect()
                ->route('evaluator.research')
                ->with('error', 'Only approved research can be deleted.');
        }

        // Delete the file if it exists
        if ($research->file_path && \Storage::disk('public')->exists($research->file_path)) {
            \Storage::disk('public')->delete($research->file_path);
        }

        // Delete the research record
        $research->delete();

        return redirect()
            ->route('evaluator.research', ['view' => 'approved'])
            ->with('success', 'Research deleted successfully.');
    }
}