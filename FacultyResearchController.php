<?php

namespace App\Http\Controllers;

use App\Models\FacultyResearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class FacultyResearchController extends Controller
{
    public function index(Request $request)
    {
        $query = FacultyResearch::with('user')->where('user_id', Auth::id());

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author', 'like', "%{$search}%")
                  ->orWhere('research_area', 'like', "%{$search}%")
                  ->orWhere('abstract', 'like', "%{$search}%")
                  ->orWhere('keyword', 'like', "%{$search}%")
                  ->orWhere('publication_year', 'like', "%{$search}%")
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $researches = $query->orderBy('created_at', 'desc')->get();

        return view('faculty-research', compact('researches'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            $this->rules(),
            $this->messages()
        );

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('active_form', 'create');
        }

        $researchArea = $request->research_area === 'Others'
            ? $request->other_research_area
            : $request->research_area;

        $uploadedFile = $request->file('file');
        $path = $uploadedFile->store('researches', 'public');
        $originalName = $uploadedFile->getClientOriginalName();

        FacultyResearch::create([
            'user_id'           => Auth::id(),
            'title'             => $request->title,
            'author'            => $request->author,
            'research_area'     => $researchArea,
            'abstract'          => $request->abstract,
            'keyword'           => $this->normalizeKeywordsForStorage($request->keyword),
            'file_path'         => $path,
            'original_filename' => $originalName,
            'status'            => 'Pending',
            'publication_year'  => (int) $request->publication_year,
        ]);

        return back()->with('success', 'Research submitted successfully!');
    }

    public function update(Request $request, $id)
    {
        $research = FacultyResearch::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$research) {
            return back()->with('error', 'Research not found or you are not authorized.');
        }

        if ($research->status !== 'Returned') {
            return back()->with('error', 'You can only edit returned research submissions.');
        }

        $validator = Validator::make(
            $request->all(),
            $this->rules(edit: true),
            $this->messages()
        );

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('active_form', 'edit')
                ->with('open_edit_id', $id);
        }

        $researchArea = $request->research_area === 'Others'
            ? $request->other_research_area
            : $request->research_area;

        $research->title = $request->title;
        $research->author = $request->author;
        $research->research_area = $researchArea;
        $research->abstract = $request->abstract;
        $research->keyword = $this->normalizeKeywordsForStorage($request->keyword);
        $research->publication_year = (int) $request->publication_year;

        if ($request->hasFile('file')) {
            if ($research->file_path && Storage::disk('public')->exists($research->file_path)) {
                Storage::disk('public')->delete($research->file_path);
            }
            $uploadedFile = $request->file('file');
            $path = $uploadedFile->store('researches', 'public');
            $originalName = $uploadedFile->getClientOriginalName();

            $research->file_path = $path;
            $research->original_filename = $originalName;
        }

        $research->status = 'Pending';
        $research->evaluator_comment = null;
        $research->save();

        return redirect()->route('faculty.research')->with('success', 'Research updated and resubmitted successfully!');
    }

    public function destroy($id)
    {
        $research = FacultyResearch::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$research) {
            return back()->with('error', 'Research not found or you are not authorized.');
        }

        if ($research->file_path && Storage::disk('public')->exists($research->file_path)) {
            Storage::disk('public')->delete($research->file_path);
        }

        $research->delete();

        return back()->with('success', 'Research deleted successfully.');
    }

    public function download($id)
    {
        $research = FacultyResearch::findOrFail($id);

        if (Auth::user()->role === 'Faculty' && $research->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        if (!Storage::disk('public')->exists($research->file_path)) {
            return back()->with('error', 'File not found.');
        }

        return Storage::disk('public')->download($research->file_path, $research->original_filename);
    }

    public function view($id)
    {
        $research = FacultyResearch::findOrFail($id);

        if (Auth::user()->role === 'Faculty' && $research->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        $path = storage_path('app/public/' . $research->file_path);

        if (!file_exists($path)) {
            return abort(404, 'File not found');
        }

        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="' . $research->original_filename . '"'
        ]);
    }

    public function search(Request $request)
    {
        $query = $request->get('search');

        $researches = FacultyResearch::with('user')
            ->where(function($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                  ->orWhere('author', 'like', "%{$query}%")
                  ->orWhere('research_area', 'like', "%{$query}%")
                  ->orWhere('keyword', 'like', "%{$query}%")
                  ->orWhere('publication_year', 'like', "%{$query}%")
                  ->orWhereHas('user', function($userQuery) use ($query) {
                      $userQuery->where('name', 'like', "%{$query}%");
                  });
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $output = '';

        if ($researches->count() > 0) {
            foreach ($researches as $research) {
                $statusClass = $research->status === 'Approved' ? 'approved' :
                               ($research->status === 'Returned' ? 'returned' : 'pending');

                $output .= '<tr>
                    <td>'.$research->id.'</td>
                    <td>'.$research->title.'</td>
                    <td>'.$research->author.'</td>
                    <td><strong>'.($research->user->name ?? 'N/A').'</strong></td>
                    <td>'.$research->research_area.'</td>
                    <td>'.\Illuminate\Support\Str::limit($research->abstract, 60).'</td>
                    <td>'.$research->keyword.'</td>
                    <td>'.$research->publication_year.'</td>
                    <td>
                        <div class="datetime-info">
                            <div class="date">'.$research->created_at->format('M d, Y').'</div>
                            <div class="time">'.$research->created_at->format('h:i A').'</div>
                        </div>
                    </td>
                    <td>'.($research->evaluator_comment ?? '-').'</td>
                    <td><span class="status-badge '.$statusClass.'">'.$research->status.'</span></td>
                    <td class="action-links">';

                if ($research->status === 'Approved') {
                    $output .= '<a href="'.asset('storage/'.$research->file_path).'" target="_blank" class="action-btn view">View</a>
                                <a href="'.route('faculty.research.download', $research->id).'" class="action-btn download">Download</a>';
                } else {
                    $output .= '<a href="'.route('faculty.research.view', $research->id).'" target="_blank" class="action-btn view">View</a>';
                }

                $output .= '<form action="'.route('faculty.research.delete', $research->id).'" method="POST" style="display:inline;">
                                '.csrf_field().'
                                '.method_field('DELETE').'
                                <button type="submit" class="action-btn delete">Delete</button>
                            </form>
                    </td>
                </tr>';
            }
        } else {
            $output .= '<tr><td colspan="12" style="text-align: center;">No research found.</td></tr>';
        }

        return $output;
    }

    private function rules(bool $edit = false): array
    {
        $currentYear = now()->year;

        return [
            'title' => [
                'required',
                'string',
                'min:2',
                'max:255',
                function ($attribute, $value, $fail) {
                    $t = trim($value ?? '');
                    if (!preg_match('/[A-Za-z]/', $t)) {
                        return $fail('Title must contain letters.');
                    }
                    if (preg_match('/(.)\1{5,}/u', $t)) {
                        return $fail('Title appears to contain excessive repeated characters.');
                    }
                    $alnum = preg_replace('/[^A-Za-z0-9]/u', '', $t);
                    $len = mb_strlen($alnum);
                    if ($len >= 10) {
                        $chars = preg_split('//u', mb_strtolower($alnum), -1, PREG_SPLIT_NO_EMPTY);
                        $unique = count(array_unique($chars));
                        $ratio = $len > 0 ? $unique / $len : 1;
                        if ($ratio < 0.3) {
                            return $fail('Title appears too repetitive. Please enter a meaningful title.');
                        }
                    }
                },
            ],
            'author'                => ['required', 'string', 'max:255'],
            'research_area'         => ['required', 'string', 'in:Humanities,Engineering,Education,Information Technology,Business,Agriculture,Fisheries,Others'],
            'other_research_area'   => ['nullable', 'string', 'max:255', 'required_if:research_area,Others'],
            'abstract'              => [
                'required',
                'string',
                'max:5000',
                function ($attribute, $value, $fail) {
                    $wordCount = str_word_count(trim(preg_replace('/\s+/', ' ', $value)));
                    if ($wordCount > 300) {
                        return $fail('Abstract must not exceed 300 words. Current: ' . $wordCount);
                    }
                    if (preg_match('/[\p{L}\p{N}]{50,}/u', $value ?? '')) {
                        return $fail('Abstract contains excessively long unbroken words (50+ chars). Please insert spaces or hyphens.');
                    }
                }
            ],
            'keyword' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $items = $this->parseKeywords($value);
                    if (count($items) === 0) {
                        return $fail('Please provide at least one keyword.');
                    }
                    if (count($items) > 20) {
                        return $fail('Too many keywords. Maximum is 20.');
                    }
                    foreach ($items as $item) {
                        if (mb_strlen($item) > 60) {
                            return $fail('Each keyword must be at most 60 characters.');
                        }
                        if (!preg_match("/^[\\p{L}\\p{N}\\s.&()'\\/+-]+\$/u", $item)) {
                            return $fail("Keywords may include letters, numbers, spaces, and . & ( ) '/ + -");
                        }
                    }
                }
            ],
            'publication_year'      => ['required', 'integer', 'min:2021', 'max:' . $currentYear],
            'file' => array_merge(
                $edit ? ['nullable'] : ['required'],
                ['mimes:pdf,doc,docx', 'max:10240']
            ),
        ];
    }

    private function messages(): array
    {
        return [
            'title.required' => 'Please enter the research title.',
            'title.min' => 'Title must be at least :min characters.',
            'author.required' => 'Please enter the author name(s).',
            'research_area.required' => 'Please select a research category.',
            'research_area.in' => 'Please select a valid research category.',
            'other_research_area.required_if' => 'Please specify your research category.',
            'abstract.required' => 'Please provide the abstract.',
            'abstract.max' => 'Abstract must not exceed :max characters.',
            'keyword.required' => 'Please provide at least one keyword.',
            'publication_year.required' => 'Please enter the publication year.',
            'publication_year.min' => 'Publication year must be 2021 or later.',
            'publication_year' => ['required', 'integer', 'min:2021'],
            'file.required' => 'Please upload your research file.',
            'file.mimes' => 'File must be a PDF, DOC, or DOCX.',
            'file.max' => 'File size must not exceed 10MB.',
        ];
    }

    private function parseKeywords(?string $raw): array
    {
        $raw = trim((string)$raw);
        if ($raw === '') return [];
        $parts = preg_split('/\s*(?:,|-)\s*/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        $parts = array_map(static fn ($s) => trim($s), $parts);
        $parts = array_filter($parts, static fn ($s) => $s !== '');
        return array_values($parts);
    }

    protected function normalizeKeywordsForStorage(?string $raw): string
    {
        $items = $this->parseKeywords($raw);
        return implode(' - ', $items);
    }
}