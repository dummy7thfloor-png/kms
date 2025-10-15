<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Exam;
use App\Models\Syllabus;
use App\Models\FacultyResearch;

class EvaluatorExamController extends Controller
{
    /**
     * Display a listing of exam submissions for evaluator review
     */
    public function index(Request $request)
    {
        $query = Exam::query();

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('course_code', 'LIKE', "%{$search}%")
                  ->orWhere('course_title', 'LIKE', "%{$search}%")
                  ->orWhere('exam_type', 'LIKE', "%{$search}%")
                  ->orWhere('semester', 'LIKE', "%{$search}%")
                  ->orWhere('academic_year', 'LIKE', "%{$search}%")
                  ->orWhere('college', 'LIKE', "%{$search}%")
                  ->orWhere('campus', 'LIKE', "%{$search}%")
                  ->orWhere('instructor', 'LIKE', "%{$search}%");
            });
        }

        $exams = $query->orderBy('created_at', 'desc')->get();

        // Pending counts for nav badges (Pending only)
        $pendingExamCount = Exam::where('status', 'Pending')->count();
        $pendingSyllabusCount = Syllabus::where('status', 'Pending')->count();
        $pendingResearchCount = FacultyResearch::where('status', 'Pending')->count();
        
        return view('evaluator-exam', compact('exams', 'pendingExamCount', 'pendingSyllabusCount', 'pendingResearchCount'));
    }

    /**
     * Update the status and evaluator comment for an exam submission
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:Pending,Approved,Returned',
            'evaluator_comment' => 'nullable|string|max:2000',
        ]);

        $exam = Exam::findOrFail($id);
        
        // Update status
        $exam->status = $request->status;
        
        // Update evaluator comment
        $exam->evaluator_comment = $request->evaluator_comment;

        // Save the changes
        $exam->save();

        // Determine success message based on status
        $statusMessages = [
            'Approved' => 'Exam has been approved successfully.',
            'Returned' => 'Exam has been returned for revision. Faculty will be notified.',
            'Pending' => 'Exam status updated to pending review.',
        ];

        $successMessage = $statusMessages[$request->status] ?? 'Exam status updated successfully.'

        ;

        return redirect()
            ->route('evaluator.exam', ['view' => request('view', 'pending')])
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

        $exam = Exam::findOrFail($id);
        $exam->evaluator_comment = $request->evaluator_comment;
        $exam->save();

        return redirect()
            ->route('evaluator.exam', ['view' => request('view', 'pending')])
            ->with('success', 'Evaluator comment saved successfully.');
    }

    /**
     * View an exam file
     */
    public function view($id)
    {
        $exam = Exam::findOrFail($id);
        $filePath = storage_path('app/public/' . $exam->file_path);

        if (!file_exists($filePath)) {
            return redirect()->back()->with('error', 'File not found.');
        }

        return response()->file($filePath);
    }

    /**
     * Download an exam file
     */
    public function download($id)
    {
        $exam = Exam::findOrFail($id);
        $filePath = storage_path('app/public/' . $exam->file_path);

        if (!file_exists($filePath)) {
            return redirect()->back()->with('error', 'File not found.');
        }

        return response()->download($filePath);
    }

    /**
     * Delete an exam submission (for approved exams only)
     */
    public function destroy($id)
    {
        $exam = Exam::findOrFail($id);

        // Optional: Only allow deletion of approved exams
        if ($exam->status !== 'Approved') {
            return redirect()
                ->route('evaluator.exam')
                ->with('error', 'Only approved exams can be deleted.');
        }

        // Delete the file if it exists
        if ($exam->file_path && \Storage::disk('public')->exists($exam->file_path)) {
            \Storage::disk('public')->delete($exam->file_path);
        }

        // Delete the exam record
        $exam->delete();

        return redirect()
            ->route('evaluator.exam', ['view' => 'approved'])
            ->with('success', 'Exam deleted successfully.');
    }
}