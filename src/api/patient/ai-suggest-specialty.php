<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';

require_once '../../config/llm.php';
require_once '../../includes/llm-service.php';

const AI_SUGGEST_MODE_FAST = 'fast';
const AI_SUGGEST_MODE_EXPERT = 'expert';
const AI_SUGGEST_MODE_DEEP = 'deep';

function getAiSuggestModeConfig(): array
{
    return [
        AI_SUGGEST_MODE_FAST => [
            'workspaceSlug' => ANYTHINGLLM_WORKSPACE_FAST,
            'label' => 'Nhanh',
            'maxSuggestions' => 2,
        ],
        AI_SUGGEST_MODE_EXPERT => [
            'workspaceSlug' => ANYTHINGLLM_WORKSPACE_REASON,
            'label' => 'Chuyên gia',
            'maxSuggestions' => 3,
        ],
        AI_SUGGEST_MODE_DEEP => [
            'workspaceSlug' => ANYTHINGLLM_WORKSPACE_DEEP,
            'label' => 'Chẩn đoán sâu',
            'maxSuggestions' => 3,
        ],
    ];
}

function normalizeAiSuggestMode(?string $mode): string
{
    $mode = trim((string)$mode);
    $allowed = [AI_SUGGEST_MODE_FAST, AI_SUGGEST_MODE_EXPERT, AI_SUGGEST_MODE_DEEP];
    return in_array($mode, $allowed, true) ? $mode : AI_SUGGEST_MODE_EXPERT;
}

// ─── Only accept POST ───
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Chỉ hỗ trợ phương thức POST.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ─── Parse request body ───
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true);
$symptoms = trim($body['symptoms'] ?? '');
$mode = normalizeAiSuggestMode($body['mode'] ?? null);
$modeConfig = getAiSuggestModeConfig()[$mode];

if ($symptoms === '' || mb_strlen($symptoms) < 5) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Vui lòng mô tả triệu chứng ít nhất 5 ký tự.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (mb_strlen($symptoms) > 1000) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Mô tả triệu chứng quá dài, vui lòng rút gọn dưới 1000 ký tự.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ─── Fetch specialties from database ───
function getSpecialtiesFromDB(mysqli $conn): array
{
    $sql = "
        SELECT
            ck.maChuyenKhoa,
            ck.tenChuyenKhoa
        FROM chuyenkhoa ck
        ORDER BY ck.tenChuyenKhoa ASC
    ";
    $result = $conn->query($sql);
    $specialties = [];
    while ($row = $result->fetch_assoc()) {
        $specialties[] = [
            'maChuyenKhoa' => $row['maChuyenKhoa'],
            'tenChuyenKhoa' => $row['tenChuyenKhoa']
        ];
    }
    return $specialties;
}

// ─── Build clean RAG message (rules + specialty list live in AnythingLLM Workspace System Prompt) ───
// Sending only the patient's symptoms ensures 100% of AnythingLLM's vector search query
// embeds actual symptoms instead of being diluted by boilerplate instructions/specialty lists.
function buildRagQueryMessage(string $symptoms): string
{
    return trim($symptoms);
}

// ─── Parse AI response to extract JSON suggestions ───
function parseAiResponse(array $llmResponse): ?array
{
    $textResponse = $llmResponse['data']['textResponse'] ?? '';
    return extractJsonFromAiResponse($textResponse, 'suggestions');
}

// ─── Main execution ───
try {
    $specialties = getSpecialtiesFromDB($conn);

    if (empty($specialties)) {
        echo json_encode([
            'success' => false,
            'message' => 'Hiện tại chưa có dữ liệu chuyên khoa trong hệ thống.'
        ], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }

    $ragMessage = buildRagQueryMessage($symptoms);
    // Isolate every triage request in its own fresh session so patients never leak chat history
    $sessionId = 'triage-' . bin2hex(random_bytes(8));
    $llmResult = callAnythingLLM($ragMessage, $modeConfig['workspaceSlug'], $sessionId, true);

    if (!$llmResult['success']) {
        echo json_encode([
            'success' => false,
            'message' => $llmResult['error']
        ], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }

    $parsed = parseAiResponse($llmResult);

    if ($parsed === null) {
        // Fallback: return raw text if JSON parsing fails
        $rawText = $llmResult['data']['textResponse'] ?? 'Không thể phân tích phản hồi từ AI.';
        echo json_encode([
            'success' => true,
            'type' => 'text',
            'message' => $rawText,
            'suggestions' => [],
            'loiKhuyen' => ''
        ], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }

    // Validate & sanitize suggestions
    $validSuggestions = [];
    $seenCodes = [];
    $specialtyMap = array_column($specialties, 'tenChuyenKhoa', 'maChuyenKhoa');
    $maxSuggestions = (int)($modeConfig['maxSuggestions'] ?? 3);

    if (is_array($parsed['suggestions'])) {
        foreach ($parsed['suggestions'] as $suggestion) {
            if (!is_array($suggestion)) {
                continue;
            }
            $maChuyenKhoa = trim((string)($suggestion['maChuyenKhoa'] ?? ''));
            // Verify the specialty exists in our database and deduplicate
            if ($maChuyenKhoa !== '' && isset($specialtyMap[$maChuyenKhoa]) && !isset($seenCodes[$maChuyenKhoa])) {
                $seenCodes[$maChuyenKhoa] = true;
                $validSuggestions[] = [
                    'maChuyenKhoa' => $maChuyenKhoa,
                    'tenChuyenKhoa' => $specialtyMap[$maChuyenKhoa],
                    'lyDo' => trim((string)($suggestion['lyDo'] ?? '')),
                    'doTinCay' => max(0, min(100, (int)($suggestion['doTinCay'] ?? 0)))
                ];
                if (count($validSuggestions) >= $maxSuggestions) {
                    break;
                }
            }
        }
    }

    echo json_encode([
        'success' => true,
        'type' => 'suggestions',
        'mode' => $mode,
        'suggestions' => $validSuggestions,
        'loiKhuyen' => trim((string)($parsed['loiKhuyen'] ?? ''))
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi hệ thống: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>
