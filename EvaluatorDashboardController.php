<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FacultyResearch;
use App\Models\Syllabus;
use App\Models\Exam;
use Illuminate\Support\Facades\DB;

class EvaluatorDashboardController extends Controller
{
    public function index()
    {
        // APPROVED Research grouped by research_area
        $researchByArea = FacultyResearch::where('status', 'Approved')
            ->select('research_area', DB::raw('COUNT(*) as total'))
            ->groupBy('research_area')
            ->get();

        // Syllabus grouped by status
        $syllabusByStatus = Syllabus::select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get();

        // APPROVED Test Questions (TQM/TQF) grouped by exam_type
        $testQuestionsByType = Exam::whereIn('exam_type', ['TQM', 'TQF'])
            ->where('status', 'Approved')
            ->select('exam_type', DB::raw('COUNT(*) as total'))
            ->groupBy('exam_type')
            ->get();

        // APPROVED TOS (TOSM/TOSF) grouped by exam_type
        $tosByType = Exam::whereIn('exam_type', ['TOSM', 'TOSF'])
            ->where('status', 'Approved')
            ->select('exam_type', DB::raw('COUNT(*) as total'))
            ->groupBy('exam_type')
            ->get();

        // Pending counts for nav badges (Pending only)
        $pendingResearchCount = FacultyResearch::where('status', 'Pending')->count();
        $pendingSyllabusCount = Syllabus::where('status', 'Pending')->count();
        $pendingExamCount     = Exam::where('status', 'Pending')->count();

        return view('evaluator-dashboard', compact(
            'researchByArea',
            'syllabusByStatus',
            'testQuestionsByType',
            'tosByType',
            'pendingResearchCount',
            'pendingSyllabusCount',
            'pendingExamCount'
        ));
    }

    // ====== Modal data endpoints (mirroring Dean, evaluator-scoped) ======

    public function getResearchByArea($area)
    {
        $research = FacultyResearch::with('user')
            ->where('research_area', $area)
            ->where('status', 'Approved')
            ->select(
                'id',
                'title',
                'author',
                'research_area',
                'abstract',
                'keyword',
                'publication_year',
                'status',
                'user_id',
                'created_at'
            )
            ->get()
            ->map(function($item){
                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'author' => $item->author,
                    'research_area' => $item->research_area,
                    'abstract' => $item->abstract,
                    'keyword' => $item->keyword,
                    'publication_year' => $item->publication_year,
                    'status' => $item->status,
                    'instructor' => $item->user ? $item->user->name : 'N/A',
                    'created_at' => $item->created_at,
                ];
            });

        return response()->json($research);
    }

    public function getSyllabusByStatus($status)
    {
        $syllabus = Syllabus::where('status', $status)
            ->select('id','course_code','course_title','instructor','semester','academic_year','status','created_at')
            ->get();

        return response()->json($syllabus);
    }

    public function getTestQuestionsByType($examType)
    {
        $testQuestions = Exam::where('exam_type', $examType)
            ->whereIn('exam_type', ['TQM', 'TQF'])
            ->where('status', 'Approved')
            ->select('exam_id','exam_type','course_code','course_title','instructor','semester','academic_year','status','created_at')
            ->get();

        return response()->json($testQuestions);
    }

    public function getTOSByType($examType)
    {
        $tos = Exam::where('exam_type', $examType)
            ->whereIn('exam_type', ['TOSM', 'TOSF'])
            ->where('status', 'Approved')
            ->select('exam_id','exam_type','course_code','course_title','instructor','semester','academic_year','status','created_at')
            ->get();

        return response()->json($tos);
    }

    public function getResearchByStatus($status)
    {
        $research = FacultyResearch::where('status', $status)
            ->get(['title','author','research_area','status']);

        return response()->json($research);
    }

    public function getExamByStatus($status)
    {
        $exam = Exam::where('status', $status)
            ->get(['exam_type','course_code','course_title','instructor','semester','academic_year','status']);

        return response()->json($exam);
    }
}