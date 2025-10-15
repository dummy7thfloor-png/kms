<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Syllabus;
use App\Models\FacultyResearch;
use App\Models\Exam;

class EvaluatorSyllabusController extends Controller
{
    /**
     * Display a listing of syllabus submissions for evaluator review
     */
public function index(Request $request)
{
    $query = Syllabus::query();

    if ($request->filled('search')) {
        $search = $request->search;
        $query->where(function ($q) use ($search) {
            $q->where('course_code', 'LIKE', "%{$search}%")
              ->orWhere('course_title', 'LIKE', "%{$search}%")
              ->orWhere('semester', 'LIKE', "%{$search}%")
              ->orWhere('academic_year', 'LIKE', "%{$search}%")
              ->orWhere('department', 'LIKE', "%{$search}%")
              ->orWhere('college', 'LIKE', "%{$search}%")
              ->orWhere('campus', 'LIKE', "%{$search}%")
              ->orWhere('instructor', 'LIKE', "%{$search}%");
        });
    }

    $syllabuses = $query->orderBy('created_at', 'desc')->get();

    $pendingSyllabusCount = Syllabus::where('status', 'Pending')->count();
    $pendingResearchCount = FacultyResearch::where('status', 'Pending')->count();
    $pendingExamCount     = Exam::where('status', 'Pending')->count(); // <- add this

    return view('evaluator-syllabus', compact(
        'syllabuses',
        'pendingSyllabusCount',
        'pendingResearchCount',
        'pendingExamCount' // <- and pass it
    ));
}
    /**
     * Update the status and evaluator comment for a syllabus submission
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
                ->with('error', 'Please add a comment explaining why this syllabus is being returned.')
                ->withInput();
        }

        $syllabus = Syllabus::findOrFail($id);

        // Update status
        $syllabus->status = $request->status;

        // Update evaluator comment
        $syllabus->evaluator_comment = $request->evaluator_comment;

        // Save the changes
        $syllabus->save();

        // Determine success message based on status
        $statusMessages = [
            'Approved' => 'Syllabus has been approved successfully.',
            'Returned' => 'Syllabus has been returned for revision. Faculty will be notified.',
            'Pending' => 'Syllabus status updated to pending review.',
        ];

        $successMessage = $statusMessages[$request->status] ?? 'Syllabus status updated successfully.';

        return redirect()
            ->route('evaluator.syllabus', ['view' => request('view', 'pending')])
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

        $syllabus = Syllabus::findOrFail($id);
        $syllabus->evaluator_comment = $request->evaluator_comment;
        $syllabus->save();

        return redirect()
            ->route('evaluator.syllabus', ['view' => request('view', 'pending')])
            ->with('success', 'Evaluator comment saved successfully.');
    }

    /**
     * Delete a syllabus submission (for approved syllabus only)
     */
    public function destroy($id)
    {
        $syllabus = Syllabus::findOrFail($id);

        // Optional: Only allow deletion of approved syllabus
        if ($syllabus->status !== 'Approved') {
            return redirect()
                ->route('evaluator.syllabus')
                ->with('error', 'Only approved syllabus can be deleted.');
        }

        // Delete the file if it exists
        if ($syllabus->file_path && \Storage::disk('public')->exists($syllabus->file_path)) {
            \Storage::disk('public')->delete($syllabus->file_path);
        }

        // Delete the syllabus record
        $syllabus->delete();

        return redirect()
            ->route('evaluator.syllabus', ['view' => 'approved'])
            ->with('success', 'Syllabus deleted successfully.');
    }
}