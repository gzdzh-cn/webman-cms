<?php
/**
 * 易优CMS
 * ============================================================================
 * 版权所有 2016-2028 海南赞赞网络科技有限公司，并保留所有权利。
 * 网站地址: http://www.eyoucms.com
 * ----------------------------------------------------------------------------
 * 如果商业用途务必到官方购买正版授权, 以免引起不必要的法律纠纷.
 * ============================================================================
 * Author: 小虎哥 <1105415366@qq.com>
 * Date: 2018-4-3
 */

namespace app\cms\compat\template\taglib\api;

final class TagGuestbookform extends Base
{
    public function getGuestbookform($typeid = '', $form_type = 0)
    {
        $options = [];
        $options += array_filter(compact('typeid','form_type'), static fn($v) => $v !== '' && $v !== null);
        if ($form_type) return (new PublicTags())->read('apiForm', ['formid'=>$typeid]);
        return (new PublicTags())->read('apiGuestbookform', $options + ['aid'=>$this->aid, 'typeid'=>$this->tid]);
    }
}
