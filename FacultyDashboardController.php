<?php 

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FacultyResearch;
use App\Models\Syllabus;
use App\Models\Exam;
use Illuminate\Support\Facades\DB;

class FacultyDashboardController extends Controller
{
    public function index()
    {
        // APPROVED Research grouped by research area
        $researchByArea = FacultyResearch::where('status', 'Approved')
            ->select('research_area', DB::raw('COUNT(*) as total'))
            ->groupBy('research_area')
            ->get();

        // Syllabus grouped by status
        $syllabusByStatus = Syllabus::select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get();

        // APPROVED Test Questions by exam_type (TQM/TQF)
        $testQuestionsByType = Exam::whereIn('exam_type', ['TQM', 'TQF'])
            ->where('status', 'Approved')
            ->select('exam_type', DB::raw('COUNT(*) as total'))
            ->groupBy('exam_type')
            ->get();

        // APPROVED TOS by exam_type (TOSM/TOSF)
        $tosByType = Exam::whereIn('exam_type', ['TOSM', 'TOSF'])
            ->where('status', 'Approved')
            ->select('exam_type', DB::raw('COUNT(*) as total'))
            ->groupBy('exam_type')
            ->get();

        return view('faculty-dashboard', compact(
            'researchByArea',
            'syllabusByStatus',
            'testQuestionsByType',
            'tosByType'
        ));
    }

    // Research by area (Approved) with abstract, instructor, and publication_year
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
                'publication_year', // added
                'status',
                'user_id',
                'created_at'
            )
            ->get()
            ->map(function($item) {
                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'author' => $item->author,
                    'research_area' => $item->research_area,
                    'abstract' => $item->abstract,
                    'keyword' => $item->keyword,
                    'publication_year' => $item->publication_year, // added
                    'status' => $item->status,
                    'instructor' => $item->user ? $item->user->name : 'N/A',
                    'created_at' => $item->created_at
                ];
            });

        return response()->json($research);
    }

    // Syllabus by status
    public function getSyllabusByStatus($status)
    {
        $syllabus = Syllabus::where('status', $status)
            ->select('id', 'course_code', 'course_title', 'instructor', 'semester', 'academic_year', 'status', 'created_at')
            ->get();

        return response()->json($syllabus);
    }

    // APPROVED Test Questions by exam_type (TQM/TQF)
    public function getTestQuestionsByType($examType)
    {
        $testQuestions = Exam::where('exam_type', $examType)
            ->where('status', 'Approved')
            ->select('exam_id', 'exam_type', 'course_code', 'course_title', 'instructor', 'semester', 'academic_year', 'status', 'created_at')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($testQuestions);
    }

    // APPROVED TOS by exam_type (TOSM/TOSF)
    public function getTOSByType($examType)
    {
        $tos = Exam::where('exam_type', $examType)
            ->where('status', 'Approved')
            ->select('exam_id', 'exam_type', 'course_code', 'course_title', 'instructor', 'semester', 'academic_year', 'status', 'created_at')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($tos);
    }
}