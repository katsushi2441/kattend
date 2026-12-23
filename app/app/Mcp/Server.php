<?php

namespace App\Mcp;

use App\Models\McpLog;

/**
 * MCP の処理（JSON-RPC 1通ぶん）。2026-12-11
 * 入口は2つあり、どちらもここを通る:
 *  - HTTP: POST /mcp（McpController。合言葉で守る）
 *  - SSH : php artisan kattend:mcp-call（手元の mcp/kattend_mcp_ssh.php が SSH で呼ぶ）
 * 呼ばれた道具は、成功も失敗もすべて mcp_logs に残す（画面「AIの操作記録」）。
 */
class Server
{
    public static function handle(array $m, string $client = 'AI', ?string $ip = null): ?array
    {
        $id = $m['id'] ?? null;
        $method = (string) ($m['method'] ?? '');
        $params = (array) ($m['params'] ?? []);
        if ($id === null && str_starts_with($method, 'notifications/')) {
            return null;
        }
        switch ($method) {
            case 'initialize':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'protocolVersion' => (string) ($params['protocolVersion'] ?? '2025-06-18'),
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'Kurage 勤怠管理', 'version' => '0.1'],
                    'instructions' => (config('kattend.demo') ? 'これは公開デモで、データはすべて見本です。' : '')
                        .'勤怠（打刻・勤務表・月の集計・申請・有給・記録）を読み、申請を点検し、本人の申請の下書きを作る窓口です。'
                        .'打刻・打刻の直接の修正・承認・差し戻し・月の締めと解除・CSV は人が画面で行い、AI にはできません。'
                        .'時間は分で返ります（打刻は丸めない）。日付・時刻は、本人の話やメールなど資料にあるものだけを使い、推測で埋めないでください。'
                        .'気になる点や点検の結果は、決めつけずに「確かめてほしいこと」として利用者に伝えてください。法律の判断はしないでください。',
                ]];
            case 'ping':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) []];
            case 'tools/list':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => Tools::definitions()]];
            case 'tools/call':
                $name = (string) ($params['name'] ?? '');
                $args = (array) ($params['arguments'] ?? []);
                try {
                    [$result, $summary] = Tools::call($name, $args, $client);
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => true, 'message' => $summary, 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]];
                } catch (\Throwable $e) {
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => false, 'message' => $e->getMessage(), 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]]];
                }
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'その操作はありません: '.$method]];
    }
}
