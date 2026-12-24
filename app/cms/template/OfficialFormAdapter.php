<?php
declare(strict_types=1);
namespace app\cms\template;

/** Only the untouched 1.7.7 samples assume fixed field IDs or display a tutorial. */
final class OfficialFormAdapter
{
    private const SOURCES = [
        '3de5cf95670edd4fe08a0593f2caca6540be04aa7f36a7a552001145d04c8a0e'=>'contact',
        '9b5c81d3a075e16b82b04b8e099ec38ec28634cee0389f8aae03efd29577e89e'=>'contact',
        '52e0a76a4682b7d624b397577a004af9c9970204d7ff25a227d5c8a43481829c'=>'job',
        '2c57c1d35b26de7934274539d98d65d1fd8c27ce4a0c9486a8863074f2bd7977'=>'job',
        '648de78ef56955505dfdf2ce92cf3a094558d7cca36ec3ba06277e701f81ad60'=>'message',
    ];

    public static function adapt(string $source): string
    {
        $kind = self::SOURCES[hash('sha256', $source)] ?? null;
        if ($kind === null) return $source;
        $fields = <<<'HTML'
<style>
.cms-feedback .eyou_form_attr{margin:0 0 1rem}
.cms-feedback input[type=text],.cms-feedback select,.cms-feedback textarea{display:block;width:100%;padding:.8rem;box-sizing:border-box;border:1px solid #d1d5db;background:#fff;color:#333}
.cms-feedback textarea{min-height:7rem}
.cms-feedback .form-button input{padding:.75rem 2rem;cursor:pointer}
</style>
<form class="cms-feedback" method="post" action="{$field.action}" {$field.formhidden} onsubmit="{$field.submit}">
    {eyou:volist name='$field.attrlist' id='entry'}
    <div class="form-group"><div class="field">{$entry.attr_html}</div></div>
    {/eyou:volist}
    {eyou:eq name='$field.IsVertify' value='1'}
    <input type="text" name="vertify" required autocomplete="off" placeholder="验证码"><img {$field.VertifyData} alt="更换验证码">
    {/eyou:eq}
    {$field.hidden}
    <div class="form-button"><input type="submit" class="button bg-yellow button-large button-block border-none radius-none text-white" value="提交"></div>
</form>
HTML;
        if ($kind === 'message') {
            $start = '<div style=" color: #ff0000">';
            $end = '</div>';
            $form = "{eyou:guestbookform type='auto'}".$fields.'{/eyou:guestbookform}';
        } else {
            $start = $kind === 'job' ? '{eyou:guestbookform ' : '{eyou:form ';
            $end = $kind === 'job' ? '{/eyou:guestbookform}' : '{/eyou:form}';
            $form = "{eyou:form type='auto' formid='1' id='field'}".$fields.'{/eyou:form}';
        }
        $from = strpos($source, $start);
        if ($from === false || ($to = strpos($source, $end, $from)) === false) return $source;
        return substr_replace($source, $form, $from, $to + strlen($end) - $from);
    }
}
