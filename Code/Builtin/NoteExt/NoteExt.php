<?php
declare(strict_types=1);


class NoteExt
{
    public static function tagSuccess(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-box" style="border-left-color:#14866d"><div class="cw-box-title">' . ($t !== '' ? $t : '完成') . '</div><div class="cw-box-body">' . $c . '</div></div>';
    }

    public static function tagDanger(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-box cw-box-warning"><div class="cw-box-title">' . ($t !== '' ? $t : '危险') . '</div><div class="cw-box-body">' . $c . '</div></div>';
    }

    public static function tagInfo(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-box cw-box-note"><div class="cw-box-title">' . ($t !== '' ? $t : '说明') . '</div><div class="cw-box-body">' . $c . '</div></div>';
    }

    public static function tagTodo(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-box" style="border-left-color:#b7791f"><div class="cw-box-title">' . ($t !== '' ? $t : '待办') . '</div><div class="cw-box-body">' . $c . '</div></div>';
    }
}
