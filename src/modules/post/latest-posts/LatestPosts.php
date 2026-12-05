<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 最新文章列表 Widget：继承官方 Widget_Contents_Post_Recent，仅额外 select text 列。
 *
 * 官方 Recent Widget 不查询 text，直接读 $archive->content / ->excerpt 只会得到空串并触发额外查询。
 * 侧栏摘要需要复用同一批行的正文，因此在该子类里把 text 一并查回（仍是一次查询），
 * $archive->content / ->excerpt / ->plainExcerpt 即可正常工作。模板中通过
 * $this->widget('Widget_Contents_Post_LatestPosts', 'pageSize=6') 调用。
 */
class Widget_Contents_Post_LatestPosts extends Widget_Contents_Post_Recent
{
    public function execute()
    {
        $this->parameter->setDefault(array(
            'pageSize' => $this->options->postsListSize,
        ));

        $this->db->fetchAll($this->select(
            'table.contents.cid',
            'table.contents.title',
            'table.contents.slug',
            'table.contents.created',
            'table.contents.modified',
            'table.contents.type',
            'table.contents.status',
            'table.contents.commentsNum',
            'table.contents.allowComment',
            'table.contents.allowPing',
            'table.contents.allowFeed',
            'table.contents.template',
            'table.contents.password',
            'table.contents.authorId',
            'table.contents.parent',
            'table.contents.text',
        )
            ->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', $this->options->time)
            ->where('table.contents.type = ?', 'post')
            ->order('table.contents.created', Typecho_Db::SORT_DESC)
            ->limit($this->parameter->pageSize), array($this, 'push'));
    }
}
