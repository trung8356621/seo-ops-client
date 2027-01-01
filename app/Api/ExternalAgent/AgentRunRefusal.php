<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

/** A rule of an Agent run said no. Nothing was written. */
final class AgentRunRefusal extends \RuntimeException
{
    private const SAID = [
        'agent_runs_unavailable' => [404, 'Máy chủ này chưa bật lượt chạy của Agent.'],
        'run_expired' => [401, 'Mã của lượt chạy đã hết hạn hoặc đã được thay bằng mã mới.'],
        'run_closed' => [409, 'Yêu cầu này đã dừng.'],
        'run_scope' => [403, 'Website nằm ngoài phạm vi của yêu cầu.'],
        'run_action_not_allowed' => [403, 'Agent không được dùng thao tác này.'],
        'run_constraint' => [409, 'Việc này trái với điều bạn đã dặn. Không có gì được ghi.'],
        'run_constraint_invalid' => [422, 'Máy chủ không nhận ra một lệnh cấm của lượt chạy này nên không thực hiện.'],
        'run_level' => [403, 'Agent chưa được mở quyền này.'],
        'run_invalid' => [422, 'Yêu cầu đăng ký lượt chạy không hợp lệ.'],
        'run_not_found' => [404, 'Không tìm thấy lượt chạy này.'],
        'run_parent' => [403, 'Lượt trước không thuộc khóa hoặc người đang dùng.'],
        'run_token_required' => [403, 'Lượt chạy này phải dùng mã của chính nó.'],
        'manager_key_required' => [403, 'Việc này cần chính bạn xác nhận trong ứng dụng.'],
        'action_not_found' => [404, 'Không tìm thấy đề xuất này.'],
        'action_invalid' => [422, 'Đề xuất không hợp lệ.'],
        'action_conflict' => [409, 'Đề xuất này đã được gửi với nội dung khác.'],
        'action_changed' => [409, 'Nội dung đã khác bản bạn xem. Không có gì được ghi; hãy xem lại.'],
        'action_expired' => [409, 'Thẻ xác nhận đã hết hạn. Không có gì được ghi.'],
        'action_void' => [409, 'Đề xuất này đã được thay hoặc đã bị hủy. Không có gì được ghi.'],
        'action_unclear' => [409, 'Chưa rõ đã ghi hay chưa. Máy chủ không tự ghi lại.'],
        'action_failed' => [409, 'Không ghi được. Đã kiểm tra lại: không có gì được ghi.'],
        'action_empty' => [409, 'Không có gì mới để ghi.'],
        'manager_lost' => [403, 'Bạn không còn quyền Manager hoặc khóa kết nối đã bị khóa. Không có gì được ghi.'],
        'undo_unavailable' => [409, 'Việc này không còn gì để hoàn tác.'],
    ];

    public readonly string $reason;

    public readonly int $status;

    /** @param array<string, mixed> $details */
    public function __construct(string $reason, ?string $message = null, public readonly array $details = [])
    {
        [$status, $said] = self::SAID[$reason] ?? [409, 'Không thực hiện được. Không có gì được ghi.'];
        $this->reason = $reason;
        $this->status = $status;
        parent::__construct($message ?? $said);
    }
}
