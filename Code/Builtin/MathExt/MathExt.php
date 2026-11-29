<?php
declare(strict_types=1);


class MathExt
{
    public static function tagFormula(array $a): string
    {
        $c = hText(trim((string)($a["content"] ?? "")));
        $t = hText(trim((string)($a["title"] ?? "")));
return '<div class="cw-panel" style="overflow-x:auto;font-family:ui-monospace,Menlo,monospace;padding:12px">' . $c . '</div>';
    }

    public static function fnCalc(array $args): string
    {
        $expr = (string)($args[0] ?? "");
        $expr = preg_replace("/[^0-9+\-*\/(). eE]/", "", $expr) ?? "";
        if ($expr === "" || strlen($expr) > 60) { return '<span class="cw-expr-error">表达式为空或过长</span>'; }
        if (preg_match("/\/0(?![0-9.])/", $expr)) { return '<span class="cw-expr-error">除以零</span>'; }
        $r = self::calc($expr);
        if (!is_int($r) && !is_float($r)) { return '<span class="cw-expr-error">无法求值</span>'; }
        return '<span class="cw-num">' . rtrim(rtrim(number_format((float)$r, 6, ".", ""), "0"), ".") . '</span>';
    }

    
    private static function calc(string $expr): ?float
    {
        $expr = str_replace(' ', '', $expr);
        if ($expr === '' || $expr[0] === '+' || $expr[strlen($expr) - 1] === '+' ) {  }

        $out = [];
        $ops = [];
        $prec = ['+' => 1, '-' => 1, '*' => 2, '/' => 2];
        $expectOperand = true;
        $i = 0;
        $n = strlen($expr);

        while ($i < $n) {
            $ch = $expr[$i];

            if (($ch >= '0' && $ch <= '9') || $ch === '.') {
                $num = '';
                while ($i < $n && (($expr[$i] >= '0' && $expr[$i] <= '9') || $expr[$i] === '.')) {
                    $num .= $expr[$i++];
                }
                if ($num === '.' || substr_count($num, '.') > 1) { return null; }
                $out[] = (float)$num;
                $expectOperand = false;
                continue;
            }

            if ($ch === '(') {
                $ops[] = $ch;
                $expectOperand = true;
                $i++;
                continue;
            }

            if ($ch === ')') {
                while ($ops && end($ops) !== '(') { $out[] = array_pop($ops); }
                if (!$ops) { return null; }
                array_pop($ops);
                $expectOperand = false;
                $i++;
                continue;
            }

            if (isset($prec[$ch])) {
                
                if ($ch === '-' && $expectOperand) { $out[] = 0.0; }
                while ($ops && end($ops) !== '(' && $prec[end($ops)] >= $prec[$ch]) {
                    $out[] = array_pop($ops);
                }
                $ops[] = $ch;
                $expectOperand = true;
                $i++;
                continue;
            }

            return null; 
        }

        if ($expectOperand) { return null; }
        while ($ops) {
            $op = array_pop($ops);
            if ($op === '(') { return null; }
            $out[] = $op;
        }

        $stack = [];
        foreach ($out as $tok) {
            if (is_float($tok) || is_int($tok)) { $stack[] = (float)$tok; continue; }
            if (count($stack) < 2) { return null; }
            $b = array_pop($stack);
            $a = array_pop($stack);
            switch ($tok) {
                case '+': $stack[] = $a + $b; break;
                case '-': $stack[] = $a - $b; break;
                case '*': $stack[] = $a * $b; break;
                case '/': if ($b == 0.0) { return null; } $stack[] = $a / $b; break;
                default: return null;
            }
        }
        return count($stack) === 1 ? (float)$stack[0] : null;
    }
}
