<?php

namespace App\Http\Controllers\Admin\Forum;

use App\Http\Controllers\Controller;
use App\Models\ForumAnswer;
use App\Models\ForumQuestion;
use App\Traits\PaginatorTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AdminForumQuestionController extends Controller
{
    use PaginatorTrait;
    //
    /**
     * List admin-created discussion topics.
     * @OA\Get(
     *     path="/admin/forum/questions",
     *     summary="List admin-created discussion topics",
     *     tags={"Admin Forum Questions"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *         required=false,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page",
     *         required=false,
     *         @OA\Schema(type="integer")
     *     ),
     * @OA\Parameter(
     *         name="search",
     *         in="query",
     *         description="Search term",
     *         required=false,
     *         @OA\Schema(type="string")
     *     ),
     * @OA\Parameter(
     *         name="filter",
     *         in="query",
     *         description="Filter by created by admin",
     *         required=false,
     *         @OA\Schema(type="enum", enum={"admin", "student"})
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Discussion topics list",
     *         @OA\JsonContent(
     *             type="array",
     *             @OA\Items(
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="question", type="string"),
     *                 @OA\Property(property="exam_type", type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="name", type="string")
     *                 ),
     *                 @OA\Property(property="admin", type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="name", type="string")
     *                 ),
     *                 @OA\Property(property="answers_count", type="integer"),
     *                 @OA\Property(property="bookmarks_count", type="integer"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time")
     *             )
     *         )
     *     )
     * )
     */
    public function index(Request $request)
    {
        $search = $request->input('search', '');
        $filter = $request->input('filter', '');
        $questions = ForumQuestion::where('deleted', 0)
            ->with([
                'examType',
                'admin' => function ($query) {
                    $query->select('id', 'fullname', 'email');
                },
                'studentProfile' => function ($query) {
                    $query->select('id', 'name', 'email');
                }
            ])
            ->when($search, function ($query) use ($search) {
                $query->where('question', 'like', '%' . $search . '%');
            })
            ->when($filter == 'admin', function ($query) use ($filter) {
                $query->where('created_by_admin', 1);
            })
            ->when($filter == 'student', function ($query) use ($filter) {
                $query->where('created_by_admin', 0);
            })
            ->withCount(['answers', 'bookmarks'])
            ->latest('id')
            ->paginate($request->input('per_page', 15));
        $data = $this->setupPagination($questions);
        return response()->json($data);
    }

    /**
     * Show discussion topic.
     * @OA\Get(
     *     path="/admin/forum/questions/{id}",
     *     summary="Show discussion topic",
     *     tags={"Admin Forum Questions"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Discussion topic ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Discussion topic",
     *         @OA\JsonContent(
     *             type="array",
     *             @OA\Items(
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="question", type="string"),
     *                 @OA\Property(property="exam_type", type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="name", type="string")
     *                 ),
     *                 @OA\Property(property="admin", type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="name", type="string")
     *                 ),
     *                 @OA\Property(property="answers_count", type="integer"),
     *                 @OA\Property(property="bookmarks_count", type="integer"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time")
     *             )
     *         )
     *     )
     * )
     */
    public function show($id)
    {
        $question = ForumQuestion::with([
            'examType',
            'admin' => function ($query) {
                $query->select('id', 'name', 'email');
            },
            'studentProfile' => function ($query) {
                $query->select('id', 'name', 'email');
            }
        ])
            ->withCount(['answers', 'bookmarks'])
            ->findOrFail($id);

        return response()->json($question);
    }
    /**
     * Store discussion topic.
     * @OA\Post(
     *     path="/admin/forum/questions",
     *     summary="Store discussion topic",
     *     tags={"Admin Forum Questions"},
     *     security={{"bearerAuth": {}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *             @OA\Property(property="exam_type_id", type="integer", example=1)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Discussion topic created successfully.",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Discussion topic created successfully."),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *                 @OA\Property(property="exam_type", type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="name", type="string", example="Public Service Commission")
     *                 ),
     *                 @OA\Property(property="admin", type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="name", type="string", example="Admin")
     *                 ),
     *                 @OA\Property(property="answers_count", type="integer", example=0),
     *                 @OA\Property(property="bookmarks_count", type="integer", example=0),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time")
     *             )
     *         )
     *     )
     * )
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'question' => 'required|string|max:1000',
            'exam_type_id' => [
                'required',
                'integer',
                Rule::exists('exam_types', 'id'),
            ],
        ]);

        $admin = Auth::guard('users')->user();

        $question = ForumQuestion::create([
            'question' => $validated['question'],
            'exam_type_id' => $validated['exam_type_id'],
            'user_id' => null,
            'admin_id' => $admin->id,
            'created_by_admin' => true,
            'deleted' => 0,
        ]);

        return response()->json([
            'message' => 'Discussion topic created successfully.',
        ], 201);
    }
    /**
     * Update discussion topic.
     * @OA\Put(
     *     path="/admin/forum/questions/{id}",
     *     summary="Update discussion topic",
     *     tags={"Admin Forum Questions"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Discussion topic ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *             @OA\Property(property="exam_type_id", type="integer", example=1)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Discussion topic updated successfully.",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Discussion topic updated successfully."),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *                 @OA\Property(property="exam_type", type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="name", type="string", example="Public Service Commission")
     *                 ),
     *                 @OA\Property(property="admin", type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="name", type="string", example="Admin")
     *                 ),
     *                 @OA\Property(property="answers_count", type="integer", example=0),
     *                 @OA\Property(property="bookmarks_count", type="integer", example=0),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time")
     *             )
     *         )
     *     )
     * )
     */
    public function update(Request $request, $id)
    {
        $question = ForumQuestion::where('created_by_admin', true)
            ->where('deleted', 0)
            ->findOrFail($id);

        $validated = $request->validate([
            'question' => 'sometimes|required|string|max:1000',
            'exam_type_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('exam_types', 'id'),
            ],
        ]);

        $question->update($validated);

        return response()->json([
            'message' => 'Discussion topic updated successfully.',
            'data' => $question->load('examType'),
        ]);
    }

    /**
     * Delete discussion topic.
     * @OA\Delete(
     *     path="/admin/forum/questions/{id}",
     *     summary="Delete discussion topic",
     *     tags={"Admin Forum Questions"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Discussion topic ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Discussion topic deleted successfully.",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Discussion topic deleted successfully.")
     *         )
     *     )
     * )
     */
    public function destroy($id)
    {
        $question = ForumQuestion::where('created_by_admin', true)
            ->where('deleted', 0)
            ->findOrFail($id);

        $question->delete();

        return response()->json([
            'message' => 'Discussion topic deleted successfully.',
        ]);
    }

    /**
     * Get discussion engagement.
     * @OA\Get(
     *     path="/admin/forum/questions/{id}/engagement",
     *     summary="Get discussion engagement",
     *     tags={"Admin Forum Questions"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Discussion topic ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page",
     *         required=false,
     *         @OA\Schema(type="integer", example=10)
     *     ),
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         description="Search query",
     *         required=false,
     *         @OA\Schema(type="string", example="Search")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Discussion engagement fetched successfully.",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Discussion engagement fetched successfully."),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="current_page", type="integer", example=1),
     *                 @OA\Property(property="data", type="array",
     *                     @OA\Items(
     *                         @OA\Property(property="id", type="integer", example=1),
     *                         @OA\Property(property="answer", type="string", example="Answer"),
     *                         @OA\Property(property="forum_question_id", type="integer", example=1),
     *                         @OA\Property(property="user_id", type="integer", example=1),
     *                         @OA\Property(property="deleted", type="integer", example=0),
     *                         @OA\Property(property="created_at", type="string", format="date-time"),
     *                         @OA\Property(property="updated_at", type="string", format="date-time")
     *                     )
     *                 ),
     *                 @OA\Property(property="per_page", type="integer", example=10),
     *                 @OA\Property(property="total", type="integer", example=1)
     *             )
     *         )
     *     )
     * )
     */
    public function engagement(Request $request, $id)
    {
        $per_page = $request->per_page ?? 10;
        $search = $request->search ?? '';
        $answer = ForumAnswer::where('forum_question_id', $id)
            ->with(['studentProfile' => fn($query) => $query->select('id', 'name', 'email')])
            ->when($search, function ($query) use ($search) {
                $query->where('answer', 'like', '%' . $search . '%');
            })
            ->latest()
            ->paginate($per_page);
        $data = $this->setupPagination($answer);
        return response()->json([
            'message' => 'Discussion engagement fetched successfully.',
            'data' => $data,
        ]);
    }
}
