<?php
declare(strict_types=1);
namespace CMUD;
final class Validator {
 public static function name(string $v): bool { $v=trim($v); return mb_strlen($v)>=2 && mb_strlen($v)<=150 && preg_match('/[\\p{L}\\p{N}]/u',$v)===1; }
 public static function studentId(string $v): bool { $v=trim($v); $max=(int)(envv('STUDENT_ID_MAX_LENGTH','50') ?: 50); return $v!=='' && mb_strlen($v)<=$max && preg_match('/^[\\p{L}\\p{N} \\/-]+$/u',$v)===1; }
 public static function phone(string $v): ?string { $n=preg_replace('/[\\s()-]+/u','',trim($v)); if (preg_match('/^01[3-9]\\d{8}$/',$n)) return '+88'.$n; if (preg_match('/^\\+8801[3-9]\\d{8}$/',$n)) return $n; if (preg_match('/^8801[3-9]\\d{8}$/',$n)) return '+'.$n; return null; }
 public static function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
}
