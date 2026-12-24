<?php
/**
 * Created by PhpStorm.
 * User: admin
 * Date: 2022/7/20
 * Time: 16:01
 */

namespace app\cms\compat\template\taglib\api;

final class TagDownloadlist extends Base
{
    public function getDownloadlist($aid = 0,$users = [])
    {
        $options = [];
        $options += array_filter(compact('aid'), static fn($v) => $v !== '' && $v !== null);
        return (new PublicTags())->read('apiDownloadpayList', $options + ['aid'=>$this->aid, 'typeid'=>$this->tid]);
    }
}
