<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Syllabus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class FacultySyllabusController extends Controller
{
    public function index(Request $request)
    {
        $query = Syllabus::where('user_id', Auth::id());

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('course_code', 'like', "%{$search}%")
                  ->orWhere('course_title', 'like', "%{$search}%")
                  ->orWhere('instructor', 'like', "%{$search}%")
                  ->orWhere('college', 'like', "%{$search}%")
                  ->orWhere('campus', 'like', "%{$search}%")
                  ->orWhere('semester', 'like', "%{$search}%")
                  ->orWhere('academic_year', 'like', "%{$search}%");
            });
        }

        $syllabuses = $query->orderBy('created_at', 'desc')->get();

        return view('faculty-syllabus', compact('syllabuses'));
    }

    public function store(Request $request)
    {
        $rules = [
            'course_code'   => [
                'required', 'string', 'min:2', 'max:255',
                function ($attribute, $value, $fail) {
                    $t = trim($value ?? '');
                    if (!preg_match('/[A-Za-z]/', $t) || !preg_match('/\d/', $t)) {
                        return $fail('Course code must include letters and numbers.');
                    }
                    if (!preg_match('/^[A-Za-z]{2,10}(?:[ -]?\d{1,4})(?:[A-Za-z0-9-]{0,4})?$/', $t)) {
                        return $fail('Course code must look like ABC 123 or ABC-123.');
                    }
                },
            ],
            'course_title'  => [
                'required', 'string', 'min:2', 'max:255',
                function ($attribute, $value, $fail) {
                    $t = trim($value ?? '');
                    if (!preg_match('/[A-Za-z]/', $t)) {
                        return $fail('Course title must contain letters.');
                    }
                    if (preg_match('/[A-Za-z]{30,}/', $t)) {
                        return $fail('Course title contains an excessively long unbroken word.');
                    }
                    if (preg_match('/(.)\1{5,}/u', $t)) {
                        return $fail('Course title appears to contain excessive repeated characters.');
                    }
                    $alnum = preg_replace('/[^A-Za-z0-9]/u', '', $t);
                    $len = mb_strlen($alnum);
                    if ($len >= 10) {
                        $chars = preg_split('//u', mb_strtolower($alnum), -1, PREG_SPLIT_NO_EMPTY);
                        $unique = count(array_unique($chars));
                        $ratio = $len > 0 ? $unique / $len : 1;
                        if ($ratio < 0.3) {
                            return $fail('Course title appears too repetitive. Please enter a meaningful title.');
                        }
                    }
                },
            ],
            'semester'      => ['required', 'string', 'in:1st Semester,2nd Semester,Mid Semester'],
            'academic_year' => [
                'required', 'string', 'max:50', 'regex:/^\d{4}-\d{4}$/',
                function ($attribute, $value, $fail) {
                    if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$value, $m)) {
                        return;
                    }
                    $y1 = (int)$m[1];
                    $y2 = (int)$m[2];
                    if ($y1 < 2025) {
                        return $fail('Academic year must start from 2025 or later.');
                    }
                    if ($y2 !== $y1 + 1) {
                        return $fail('Academic years must be consecutive (e.g., 2025-2026).');
                    }
                },
            ],
            'campus'        => ['required', 'string', 'in:Caramoan,Goa,Lagonoy,Sagnay,Salogon,San Jose,Tinambac', 'max:255'],
            'college'       => [
                'required', 'string', 'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    $campus = $request->input('campus');
                    $map = $this->allowedCollegesByCampus();
                    if (!$campus || !isset($map[$campus]) || !in_array($value, $map[$campus], true)) {
                        return $fail('Please select a valid college for the chosen campus.');
                    }
                },
            ],
            'file'          => ['required', 'mimes:pdf,doc,docx', 'max:10240'],
        ];

        $messages = [
            'course_code.required'   => 'Please enter the course code.',
            'course_code.min'        => 'Course code must be at least :min characters.',
            'course_title.required'  => 'Please enter the course title.',
            'course_title.min'       => 'Course title must be at least :min characters.',
            'semester.required'      => 'Please select a semester.',
            'semester.in'            => 'Please select a valid semester.',
            'academic_year.required' => 'Please enter the academic year.',
            'academic_year.regex'    => 'Academic year format must be YYYY-YYYY.',
            'campus.required'        => 'Please select a campus.',
            'campus.in'              => 'Please select a valid campus.',
            'college.required'       => 'Please select a college.',
            'file.required'          => 'Please upload your syllabus file.',
            'file.mimes'             => 'File must be a PDF, DOC, or DOCX.',
            'file.max'               => 'File size must not exceed 10MB.',
        ];

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('active_form', 'create');
        }

        $uploadedFile = $request->file('file');
        $path = $uploadedFile->store('syllabuses', 'public');
        $originalName = $uploadedFile->getClientOriginalName();

        $syllabus = Syllabus::create([
            'user_id'           => Auth::id(),
            'course_code'       => $request->course_code,
            'course_title'      => $request->course_title,
            'semester'          => $request->semester,
            'academic_year'     => $request->academic_year,
            'campus'            => $request->campus,
            'college'           => $request->college,
            'instructor'        => Auth::user()->name,
            'file_path'         => $path,
            'original_filename' => $originalName,
            'status'            => 'Pending',
        ]);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Syllabus submitted successfully.',
                'syllabus' => [
                    'id' => $syllabus->id,
                    'course_code' => $syllabus->course_code,
                    'course_title' => $syllabus->course_title,
                    'semester' => $syllabus->semester,
                    'academic_year' => $syllabus->academic_year,
                    'campus' => $syllabus->campus,
                    'college' => $syllabus->college,
                    'instructor' => $syllabus->instructor,
                    'status' => $syllabus->status,
                    'created_at' => $syllabus->created_at->setTimezone('Asia/Manila')->format('M d, Y'),
                    'created_time' => $syllabus->created_at->setTimezone('Asia/Manila')->format('h:i A'),
                    'evaluator_comment' => $syllabus->evaluator_comment,
                    'view_url' => route('faculty.syllabus.view', $syllabus->id),
                    'download_url' => route('faculty.syllabus.download', $syllabus->id),
                ],
            ]);
        }

        return redirect()->route('faculty.syllabus')->with('success', 'Syllabus submitted successfully.');
    }

    public function view($id)
    {
        $syllabus = Syllabus::findOrFail($id);

        if (Auth::user()->role === 'Faculty' && $syllabus->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        $path = storage_path('app/public/' . $syllabus->file_path);

        if (!file_exists($path)) {
            return abort(404, 'File not found');
        }

        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="' . $syllabus->original_filename . '"'
        ]);
    }

    public function download($id)
    {
        $syllabus = Syllabus::findOrFail($id);

        if (Auth::user()->role === 'Faculty' && $syllabus->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        if (!Storage::disk('public')->exists($syllabus->file_path)) {
            return back()->with('error', 'File not found.');
        }

        return Storage::disk('public')->download($syllabus->file_path, $syllabus->original_filename);
    }

    public function edit($id)
    {
        $syllabus = Syllabus::where('id', $id)->where('user_id', Auth::id())->first();

        if (!$syllabus) {
            return redirect()->back()->with('error', 'Syllabus not found or you are not authorized.');
        }

        return view('faculty-syllabus-edit', compact('syllabus'));
    }

    public function update(Request $request, $id)
    {
        $syllabus = Syllabus::where('id', $id)->where('user_id', Auth::id())->first();

        if (!$syllabus) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Syllabus not found or you are not authorized.'], 404);
            }
            return redirect()->back()->with('error', 'Syllabus not found or you are not authorized.');
        }

        $rules = [
            'course_code'   => [
                'required', 'string', 'min:2', 'max:255',
                function ($attribute, $value, $fail) {
                    $t = trim($value ?? '');
                    if (!preg_match('/[A-Za-z]/', $t) || !preg_match('/\d/', $t)) {
                        return $fail('Course code must include letters and numbers.');
                    }
                    if (!preg_match('/^[A-Za-z]{2,10}(?:[ -]?\d{1,4})(?:[A-Za-z0-9-]{0,4})?$/', $t)) {
                        return $fail('Course code must look like ABC 123 or ABC-123.');
                    }
                },
            ],
            'course_title'  => [
                'required', 'string', 'min:2', 'max:255',
                function ($attribute, $value, $fail) {
                    $t = trim($value ?? '');
                    if (!preg_match('/[A-Za-z]/', $t)) {
                        return $fail('Course title must contain letters.');
                    }
                    if (preg_match('/[A-Za-z]{30,}/', $t)) {
                        return $fail('Course title contains an excessively long unbroken word.');
                    }
                    if (preg_match('/(.)\1{5,}/u', $t)) {
                        return $fail('Course title appears to contain excessive repeated characters.');
                    }
                    $alnum = preg_replace('/[^A-Za-z0-9]/u', '', $t);
                    $len = mb_strlen($alnum);
                    if ($len >= 10) {
                        $chars = preg_split('//u', mb_strtolower($alnum), -1, PREG_SPLIT_NO_EMPTY);
                        $unique = count(array_unique($chars));
                        $ratio = $len > 0 ? $unique / $len : 1;
                        if ($ratio < 0.3) {
                            return $fail('Course title appears too repetitive. Please enter a meaningful title.');
                        }
                    }
                },
            ],
            'semester'      => ['required', 'string', 'in:1st Semester,2nd Semester,Mid Semester'],
            'academic_year' => [
                'required', 'string', 'max:50', 'regex:/^\d{4}-\d{4}$/',
                function ($attribute, $value, $fail) {
                    if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$value, $m)) {
                        return;
                    }
                    $y1 = (int)$m[1];
                    $y2 = (int)$m[2];
                    if ($y1 < 2025) {
                        return $fail('Academic year must start from 2025 or later.');
                    }
                    if ($y2 !== $y1 + 1) {
                        return $fail('Academic years must be consecutive (e.g., 2025-2026).');
                    }
                },
            ],
            'campus'        => ['required', 'string', 'in:Caramoan,Goa,Lagonoy,Sagnay,Salogon,San Jose,Tinambac', 'max:255'],
            'college'       => [
                'required', 'string', 'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    $campus = $request->input('campus');
                    $map = $this->allowedCollegesByCampus();
                    if (!$campus || !isset($map[$campus]) || !in_array($value, $map[$campus], true)) {
                        return $fail('Please select a valid college for the chosen campus.');
                    }
                },
            ],
            'file'          => ['nullable', 'mimes:pdf,doc,docx', 'max:10240'],
        ];

        $messages = [
            'course_code.required'   => 'Please enter the course code.',
            'course_code.min'        => 'Course code must be at least :min characters.',
            'course_title.required'  => 'Please enter the course title.',
            'course_title.min'       => 'Course title must be at least :min characters.',
            'semester.required'      => 'Please select a semester.',
            'semester.in'            => 'Please select a valid semester.',
            'academic_year.required' => 'Please enter the academic year.',
            'academic_year.regex'    => 'Academic year format must be YYYY-YYYY.',
            'campus.required'        => 'Please select a campus.',
            'campus.in'              => 'Please select a valid campus.',
            'college.required'       => 'Please select a college.',
            'file.mimes'             => 'File must be a PDF, DOC, or DOCX.',
            'file.max'               => 'File size must not exceed 10MB.',
        ];

        $validator = Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('active_form', 'edit')
                ->with('open_edit_id', $id);
        }

        $updateData = [
            'course_code'   => $request->course_code,
            'course_title'  => $request->course_title,
            'semester'      => $request->semester,
            'academic_year' => $request->academic_year,
            'campus'        => $request->campus,
            'college'       => $request->college,
            'status'        => 'Pending',
            'evaluator_comment' => null,
        ];

        if ($request->hasFile('file')) {
            if ($syllabus->file_path && Storage::disk('public')->exists($syllabus->file_path)) {
                Storage::disk('public')->delete($syllabus->file_path);
            }
            $uploadedFile = $request->file('file');
            $path = $uploadedFile->store('syllabuses', 'public');
            $originalName = $uploadedFile->getClientOriginalName();
            $updateData['file_path'] = $path;
            $updateData['original_filename'] = $originalName;
        }

        $syllabus->update($updateData);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Syllabus updated successfully.',
                'syllabus' => [
                    'id' => $syllabus->id,
                    'course_code' => $syllabus->course_code,
                    'course_title' => $syllabus->course_title,
                    'semester' => $syllabus->semester,
                    'academic_year' => $syllabus->academic_year,
                    'campus' => $syllabus->campus,
                    'college' => $syllabus->college,
                    'instructor' => $syllabus->instructor,
                    'status' => $syllabus->status,
                    'created_at' => $syllabus->created_at->setTimezone('Asia/Manila')->format('M d, Y'),
                    'created_time' => $syllabus->created_at->setTimezone('Asia/Manila')->format('h:i A'),
                    'evaluator_comment' => $syllabus->evaluator_comment,
                    'view_url' => route('faculty.syllabus.view', $syllabus->id),
                    'download_url' => route('faculty.syllabus.download', $syllabus->id),
                ]
            ]);
        }

        return redirect()->route('faculty.syllabus')->with('success', 'Syllabus updated successfully.');
    }

    public function destroy(Request $request, $id)
    {
        $syllabus = Syllabus::where('id', $id)->where('user_id', Auth::id())->first();

        if (!$syllabus) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Syllabus not found or you are not authorized.'], 404);
            }
            return redirect()->back()->with('error', 'Syllabus not found or you are not authorized.');
        }

        if ($syllabus->file_path && Storage::disk('public')->exists($syllabus->file_path)) {
            Storage::disk('public')->delete($syllabus->file_path);
        }

        $syllabus->delete();

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Syllabus deleted successfully.', 'id' => (int)$id]);
        }

        return redirect()->route('faculty.syllabus')->with('success', 'Syllabus deleted successfully.');
    }

    public function search(Request $request)
    {
        $query = $request->get('search');

        $syllabuses = Syllabus::where('user_id', Auth::id())
            ->where(function($q) use ($query) {
                $q->where('course_code', 'like', "%{$query}%")
                  ->orWhere('course_title', 'like', "%{$query}%")
                  ->orWhere('instructor', 'like', "%{$query}%")
                  ->orWhere('college', 'like', "%{$query}%")
                  ->orWhere('campus', 'like', "%{$query}%")
                  ->orWhere('semester', 'like', "%{$query}%")
                  ->orWhere('academic_year', 'like', "%{$query}%");
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $output = '';

        if ($syllabuses->count() > 0) {
            foreach ($syllabuses as $syllabus) {
                $statusClass = $syllabus->status === 'Approved' ? 'approved' :
                               ($syllabus->status === 'Returned' ? 'returned' : 'pending');

                $output .= '<tr id="syllabus-row-'.$syllabus->id.'">
                    <td><strong>'.$syllabus->id.'</strong></td>
                    <td><span class="badge bg-primary"><strong>'.$syllabus->course_code.'</strong></span></td>
                    <td>'.$syllabus->course_title.'</td>
                    <td>'.$syllabus->semester.'</td>
                    <td>'.$syllabus->academic_year.'</td>
                    <td>'.$syllabus->campus.'</td>
                    <td>'.$syllabus->college.'</td>
                    <td><div class="instructor-info">'.$syllabus->instructor.'</div></td>
                    <td>
                        <div class="datetime-info">
                            <div class="date">'.$syllabus->created_at->setTimezone('Asia/Manila')->format('M d, Y').'</div>
                            <div class="time">'.$syllabus->created_at->setTimezone('Asia/Manila')->format('h:i A').'</div>
                        </div>
                    </td>
                    <td>'.($syllabus->evaluator_comment ?? '-').'</td>
                    <td><span class="status-badge '.$statusClass.'">'.$syllabus->status.'</span></td>
                    <td class="action-links">';

                if ($syllabus->status === 'Approved') {
                    $output .= '<a href="'.asset('storage/'.$syllabus->file_path).'" target="_blank" class="action-btn view">View</a>
                                <a href="'.route('faculty.syllabus.download', $syllabus->id).'" class="action-btn download">Download</a>';
                } elseif ($syllabus->status === 'Returned') {
                    $output .= '<a href="'.route('faculty.syllabus.view', $syllabus->id).'" target="_blank" class="action-btn view">View</a>';
                } else {
                    $output .= '<a href="'.route('faculty.syllabus.view', $syllabus->id).'" target="_blank" class="action-btn view">View</a>';
                }

                $output .= '<button type="button" class="action-btn delete" onclick="openDeleteModal('.$syllabus->id.', \''.e($syllabus->course_code).'\', \''.e($syllabus->course_title).'\')">Delete</button>';

                $output .= '</td></tr>';
            }
        } else {
            $output .= '<tr id="empty-state-row"><td colspan="12" style="text-align: center;">No syllabus found.</td></tr>';
        }

        return $output;
    }

    protected function allowedCollegesByCampus(): array
    {
        return [
            "Caramoan" => ["College of Sustainable Communities and Ecosystems (CSCE)"],
            "Goa" => [
                "College of Arts and Humanities (CAH)",
                "College of Business and Management (CBM)",
                "College of Education (CED)",
                "College of Engineering and Computational Science (CEC)",
                "College of Sciences (COS)"
            ],
            "Lagonoy" => ["College of Public Safety and Community Health (CPSCH)"],
            "Sagnay" => ["College of Fisheries and Marine Science (CFMS)"],
            "Salogon" => ["College of Agribusiness and Community Development (CACD)"],
            "San Jose" => ["College of Hospitality and Tourism Management (CHTM)"],
            "Tinambac" => ["College of Environmental Science and Design (CESD)"],
        ];
    }
}