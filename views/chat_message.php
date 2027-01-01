<?php
/** Satu gelembung pesan. Dipakai saat halaman dimuat dan saat polling, sehingga tampilannya selalu sama. */
const CHAT_EMOJI = ['like' => '👍', 'love' => '❤️', 'laugh' => '😂', 'wow' => '😮', 'sad' => '😢'];

function chat_reactions_html(array $counts): string
{
    $out = '';
    foreach ($counts as $key => $n) { $out .= '<span class="ch-chip">' . (CHAT_EMOJI[$key] ?? '') . ' ' . (int) $n . '</span>'; }
    return $out;
}

function chat_message_html(array $m, array $user, bool $isGroup, string $action, array $counts): string
{
    $mine  = (int) $m['user_id'] === (int) $user['id'];
    $color = XpService::atLeast($m['tier'], 'silver') ? (XpService::COLORS[$m['name_color'] ?? 'default'] ?? '') : '';
    $id    = (int) $m['id'];
    ob_start(); ?>
<div class="ch-row<?= $mine ? ' mine' : '' ?>" data-id="<?= $id ?>">
  <img class="ch-av" src="<?= e(avatar_url($m['avatar'])) ?>" alt="">
  <div class="ch-bubble">
<?php if (!$mine && ($isGroup || $color)): ?>    <div class="ch-name"<?= $color ? ' style="color:' . $color . '"' : '' ?>><?= e($m['sender'] ?? 'Deleted account') ?></div><?php endif; ?>
<?php if ($m['deleted']): ?>    <div class="ch-deleted">Message deleted</div>
<?php else: ?>
<?php if ($m['image']): ?>    <a class="ch-img" href="chat-image.php?id=<?= $id ?>" target="_blank" rel="noopener"><img src="chat-image.php?id=<?= $id ?>" alt="Shared image"></a><?php endif; ?>
<?php if ($m['body'] !== ''): ?>    <div class="ch-text"><?= e($m['body']) ?></div><?php endif; ?>
<?php endif; ?>
    <div class="ch-react"><?= $m['deleted'] ? '' : chat_reactions_html($counts) ?></div>
    <div class="ch-meta">
<?php if (!$m['deleted']): ?>
<?php if (XpService::atLeast($user['tier'], 'silver')): ?>
      <details><summary>React</summary>
        <form method="post" action="<?= e($action) ?>" data-react><?= csrf_field() ?><input type="hidden" name="action" value="react"><input type="hidden" name="message_id" value="<?= $id ?>">
<?php foreach (CHAT_EMOJI as $key => $icon): ?><button class="btn btn-sm btn-light" name="emoji" value="<?= $key ?>" aria-label="<?= $key ?>"><?= $icon ?></button><?php endforeach; ?>
        </form>
      </details>
<?php endif; ?>
      <details><summary><?= $mine ? 'Delete' : 'Report' ?></summary>
        <form method="post" action="<?= e($action) ?>"><?= csrf_field() ?><input type="hidden" name="message_id" value="<?= $id ?>">
<?php if ($mine): ?><button class="btn btn-sm btn-outline-danger" name="action" value="delete">Delete message</button>
<?php else: ?><input class="form-control form-control-sm mb-1" name="reason" maxlength="255" placeholder="Reason (optional)" aria-label="Reason"><button class="btn btn-sm btn-outline-danger" name="action" value="report">Report to admin</button>
<?php endif; ?>
        </form>
      </details>
<?php endif; ?>
      <time><?= e(substr($m['created_at'], 11, 5)) ?></time>
    </div>
  </div>
</div>
<?php
    return ob_get_clean();
}
