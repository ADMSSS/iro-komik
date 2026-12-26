<?php

declare(strict_types=1);

function social_test_root(): string
{
    return dirname(__DIR__);
}

function social_test_load(): void
{
    $root = social_test_root();
    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    assert_true(is_file($root . '/models/NotificationModel.php'), 'Missing models/NotificationModel.php');
    assert_true(is_file($root . '/models/CollectionModel.php'), 'Missing models/CollectionModel.php');
    assert_true(is_file($root . '/models/ReviewCommentModel.php'), 'Missing models/ReviewCommentModel.php');
    assert_true(is_file($root . '/models/CommunityModel.php'), 'Missing models/CommunityModel.php');
    require_once $root . '/models/ComicModel.php';
    require_once $root . '/models/GamificationModel.php';
    require_once $root . '/models/NotificationModel.php';
    require_once $root . '/models/CollectionModel.php';
    require_once $root . '/models/ReviewCommentModel.php';
    require_once $root . '/models/CommunityModel.php';
}

function social_test_reset_db(): void
{
    $pdo = db();
    $tables = array(
        'notifications',
        'announcement_reads',
        'community_poll_votes',
        'community_poll_options',
        'community_polls',
        'community_post_votes',
        'community_posts',
        'comment_votes',
        'comments',
        'review_votes',
        'reviews',
        'collection_likes',
        'collection_items',
        'collections',
        'comic_views_log',
        'user_comic_notes',
        'reading_queue',
        'reading_history',
        'user_ratings',
        'user_follows',
        'chapter_pages',
        'chapters',
        'comic_trackers',
        'comic_formats',
        'comic_tags',
        'comic_genres',
        'comics',
        'user_titles',
        'users',
        'genres',
        'tags',
    );
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tables as $table) {
            $pdo->exec('TRUNCATE TABLE ' . $table);
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

function social_test_insert_user(string $username, string $email, string $role = 'user'): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, display_name, email, password_hash, role, avatar_path, status)
         VALUES (:u, :d, :e, :p, :r, :a, :s)'
    );
    $stmt->execute(array(
        ':u' => $username,
        ':d' => 'Nama ' . ucfirst($username),
        ':e' => $email,
        ':p' => '$2y$10$dummyHashForSocialTestsOnly1234567890abcdefgh',
        ':r' => $role,
        ':a' => '/uploads/avatars/' . $username . '.png',
        ':s' => 'active',
    ));

    return (int) $pdo->lastInsertId();
}

function social_test_insert_comic(string $slug, string $title, string $type = 'manga'): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO comics (slug, title, synopsis, cover_path, type, status, content_rating, demographic, release_year)
         VALUES (:slug, :title, :syn, :cover, :type, :status, :rating, :demo, :yr)'
    );
    $stmt->execute(array(
        ':slug' => $slug,
        ':title' => $title,
        ':syn' => 'Sinopsis ' . $title,
        ':cover' => '/uploads/covers/' . $slug . '.webp',
        ':type' => $type,
        ':status' => 'releasing',
        ':rating' => 'safe',
        ':demo' => 'shounen',
        ':yr' => 2024,
    ));

    return (int) $pdo->lastInsertId();
}

function social_test_insert_chapter(int $comicId, float $num, string $title = ''): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO chapters (comic_id, chapter_number, title) VALUES (:cid, :num, :title)'
    );
    $stmt->execute(array(
        ':cid' => $comicId,
        ':num' => $num,
        ':title' => $title,
    ));

    return (int) $pdo->lastInsertId();
}

function social_test_attach_genre(int $comicId, string $name, string $slug): void
{
    $pdo = db();
    $pdo->prepare('INSERT IGNORE INTO genres (name, slug) VALUES (:n, :s)')->execute(array(
        ':n' => $name,
        ':s' => $slug,
    ));
    $sel = $pdo->prepare('SELECT id FROM genres WHERE slug = :s LIMIT 1');
    $sel->execute(array(':s' => $slug));
    $gid = (int) $sel->fetchColumn();
    $pdo->prepare('INSERT IGNORE INTO comic_genres (comic_id, genre_id) VALUES (:c, :g)')->execute(array(
        ':c' => $comicId,
        ':g' => $gid,
    ));
}

function social_test_attach_tag(int $comicId, string $name, string $slug): void
{
    $pdo = db();
    $pdo->prepare('INSERT IGNORE INTO tags (name, slug) VALUES (:n, :s)')->execute(array(
        ':n' => $name,
        ':s' => $slug,
    ));
    $sel = $pdo->prepare('SELECT id FROM tags WHERE slug = :s LIMIT 1');
    $sel->execute(array(':s' => $slug));
    $tid = (int) $sel->fetchColumn();
    $pdo->prepare('INSERT IGNORE INTO comic_tags (comic_id, tag_id) VALUES (:c, :t)')->execute(array(
        ':c' => $comicId,
        ':t' => $tid,
    ));
}

function social_test_get_user_xp(int $userId): int
{
    $stmt = db()->prepare('SELECT iro_xp FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(array(':id' => $userId));

    return (int) $stmt->fetchColumn();
}

function test_social_collections_crud_visibility_composition_and_like_notification(): void
{
    social_test_load();
    social_test_reset_db();

    $owner = social_test_insert_user('kurator', 'kurator@example.test');
    $viewer = social_test_insert_user('pembaca', 'pembaca@example.test');

    $c1 = social_test_insert_comic('komik-1', 'Komik Satu', 'manhwa');
    $c2 = social_test_insert_comic('komik-2', 'Komik Dua', 'manhwa');
    $c3 = social_test_insert_comic('komik-3', 'Komik Tiga', 'manga');
    $c4 = social_test_insert_comic('komik-4', 'Komik Empat', 'manhua');
    $c5 = social_test_insert_comic('komik-5', 'Komik Lima', 'manga');

    social_test_attach_genre($c1, 'Action', 'action');
    social_test_attach_genre($c2, 'Action', 'action');
    social_test_attach_genre($c2, 'Fantasy', 'fantasy');
    social_test_attach_genre($c3, 'Action', 'action');
    social_test_attach_tag($c1, 'System', 'system');
    social_test_attach_tag($c2, 'System', 'system');
    social_test_attach_tag($c3, 'Reincarnation', 'reincarnation');

    $colId = CollectionModel::create($owner, 'Daftar Manhwa Terbaik', 'Pilihan minggu ini', true);
    assert_true($colId > 0, 'Collection ID should be positive');

    $privId = CollectionModel::create($owner, 'Rahasia Pribadi', 'Hanya saya', false);
    assert_null(CollectionModel::getDetail($privId, null), 'Guest cannot view private collection');
    assert_null(CollectionModel::getDetail($privId, $viewer), 'Other user cannot view private collection');
    $privOwnerDetail = CollectionModel::getDetail($privId, $owner);
    assert_not_null($privOwnerDetail, 'Owner can view private collection');
    assert_true($privOwnerDetail['is_owner'], 'Owner flag should be true');

    // Update restricted to owner
    assert_false(CollectionModel::update($colId, $viewer, 'Bajakan', '', true), 'Non-owner cannot update');
    assert_true(CollectionModel::update($colId, $owner, 'Kurasi Manhwa Pilihan', 'Top 5 seru', true), 'Owner can update');
    // Idempotent update with identical values still returns true
    assert_true(CollectionModel::update($colId, $owner, 'Kurasi Manhwa Pilihan', 'Top 5 seru', true), 'Idempotent owner update returns true');

    // Toggle items (add 5 comics)
    foreach (array($c1, $c2, $c3, $c4, $c5) as $idx => $cid) {
        $res = CollectionModel::toggleItem($colId, $owner, $cid);
        assert_true($res['in_collection'], 'Comic should be added');
        assert_same($idx + 1, $res['item_count'], 'Item count increments');
    }

    // Non-owner cannot toggle item
    assert_throws(RuntimeException::class, static function () use ($colId, $viewer, $c1): void {
        CollectionModel::toggleItem($colId, $viewer, $c1);
    }, 'Non-owner toggleItem must throw');

    // Dropdown helper
    $dropdown = CollectionModel::getUserCollectionsForComic($owner, $c1);
    assert_same(2, count($dropdown), 'Owner has 2 collections');
    $foundFlags = array();
    foreach ($dropdown as $row) {
        $foundFlags[(int) $row['id']] = array('has_comic' => $row['has_comic'], 'item_count' => $row['item_count']);
    }
    assert_true($foundFlags[$colId]['has_comic'], 'Public collection has comic 1');
    assert_same(5, $foundFlags[$colId]['item_count'], 'Public collection has 5 items');
    assert_false($foundFlags[$privId]['has_comic'], 'Private collection does not have comic 1');

    // Remove one item then re-add to verify toggle off
    $removed = CollectionModel::toggleItem($colId, $owner, $c5);
    assert_false($removed['in_collection'], 'Comic 5 should be removed');
    assert_same(4, $removed['item_count'], 'Item count drops to 4');
    CollectionModel::toggleItem($colId, $owner, $c5);

    // Public list checks: private hidden, max 4 preview covers
    $publicList = CollectionModel::listPublic('Kurasi', 'popular', 1, 12);
    assert_same(1, $publicList['total'], 'Only 1 public collection matches search');
    assert_same(4, count($publicList['items'][0]['preview_covers']), 'Preview covers capped at 4');
    assert_same('Nama Kurator', $publicList['items'][0]['owner_display_name'], 'Owner display name present');
    assert_same('kurator', $publicList['items'][0]['owner_username'], 'Owner username present');

    // Detail composition stats
    $detail = CollectionModel::getDetail($colId, $viewer);
    assert_not_null($detail, 'Public collection visible to viewer');
    assert_false($detail['is_owner'], 'Viewer is not owner');
    assert_false($detail['liked_by_viewer'], 'Not yet liked');
    assert_same(5, count($detail['items']), '5 items returned');
    assert_same(2, $detail['stats']['types']['manhwa'], '2 manhwa in stats.types');
    assert_same(2, $detail['stats']['types']['manga'], '2 manga in stats.types');
    assert_same(1, $detail['stats']['types']['manhua'], '1 manhua in stats.types');
    assert_same('Action', $detail['stats']['main_genres'][0]['name'], 'Action is top genre');
    assert_same(3, $detail['stats']['main_genres'][0]['count'], 'Action count is 3');
    assert_same('System', $detail['stats']['main_tags'][0]['name'], 'System is top tag');
    assert_same(2, $detail['stats']['main_tags'][0]['count'], 'System count is 2');

    // Private collection cannot be liked by non-owner
    assert_throws(RuntimeException::class, static function () use ($privId, $viewer): void {
        CollectionModel::toggleLike($privId, $viewer);
    }, 'Cannot like private collection');

    // Like triggers community notification to owner
    $likeRes = CollectionModel::toggleLike($colId, $viewer);
    assert_true($likeRes['liked'], 'Viewer liked collection');
    assert_same(1, $likeRes['likes_count'], 'Likes count is 1');

    $ownerUnread = NotificationModel::getUnreadCounts($owner);
    assert_same(1, $ownerUnread['community'], 'Owner receives 1 community notification on like');
    $ownerNotifs = NotificationModel::listNotifications($owner, 'community', false, 10);
    assert_same(1, count($ownerNotifs), '1 community notification listed');
    assert_contains('Kurasi Manhwa Pilihan', $ownerNotifs[0]['subtitle'], 'Notification mentions collection title');

    // Liked tab in listByUser
    $likedList = CollectionModel::listByUser($viewer, 'liked', '');
    assert_same(1, count($likedList), 'Viewer liked tab has 1 collection');
    assert_same(4, count($likedList[0]['preview_covers']), 'Liked collection includes up to 4 preview covers');

    // Owner liking own collection does not send self-notification
    CollectionModel::toggleLike($colId, $owner);
    $ownerUnreadAfterSelf = NotificationModel::getUnreadCounts($owner);
    assert_same(1, $ownerUnreadAfterSelf['community'], 'Self-like does not trigger notification');

    // Unlike works
    $unlikeRes = CollectionModel::toggleLike($colId, $viewer);
    assert_false($unlikeRes['liked'], 'Second toggle unlikes');
    assert_same(1, $unlikeRes['likes_count'], 'Only owner like remains');

    // Delete restricted to owner
    assert_false(CollectionModel::delete($privId, $viewer), 'Non-owner cannot delete');
    assert_true(CollectionModel::delete($privId, $owner), 'Owner can delete');
    assert_null(CollectionModel::getDetail($privId, $owner), 'Deleted collection gone');
}

function test_social_reviews_summary_and_comments_spoiler_reply_votes(): void
{
    social_test_load();
    social_test_reset_db();

    db()->exec(
        "INSERT IGNORE INTO title_missions (code, label, description, tier, condition_type, condition_target, threshold, is_active)
         VALUES ('sharp_critic', 'Pengulas Tajam', 'Tulis minimal 1 ulasan komik.', 'uncommon', 'reviews_total', '', 1, 1)"
    );

    $u1 = social_test_insert_user('reviewer1', 'r1@example.test');
    $u2 = social_test_insert_user('reviewer2', 'r2@example.test');
    $u3 = social_test_insert_user('commenter', 'c1@example.test');
    $comicId = social_test_insert_comic('solo-test', 'Solo Test', 'manhwa');

    // Validation failures
    assert_throws(InvalidArgumentException::class, static function () use ($u1, $comicId): void {
        ReviewCommentModel::saveReview($u1, $comicId, 'invalid', 8, 'Bagus');
    }, 'Invalid verdict rejected');
    assert_throws(InvalidArgumentException::class, static function () use ($u1, $comicId): void {
        ReviewCommentModel::saveReview($u1, $comicId, 'recommended', 11, 'Bagus');
    }, 'Score > 10 rejected');

    // First review awards +25 XP and sharp_critic title
    $r1 = ReviewCommentModel::saveReview($u1, $comicId, 'recommended', 9, 'Luar biasa!', array('Art Bagus', 'Cerita Kuat', 'Art Bagus'), false);
    assert_true($r1['is_new'], 'First review marked is_new');
    assert_same(25, social_test_get_user_xp($u1), 'Review grants +25 XP');
    assert_same(2, count($r1['praise_tags']), 'Duplicate praise tags stripped');

    $titlesStmt = db()->prepare('SELECT code FROM user_titles WHERE user_id = :uid');
    $titlesStmt->execute(array(':uid' => $u1));
    $codes = $titlesStmt->fetchAll(PDO::FETCH_COLUMN);
    assert_true(in_array('sharp_critic', $codes, true), 'sharp_critic title unlocked');

    // Second save by same user updates instead of creating duplicate row & does NOT re-award XP
    $r1Updated = ReviewCommentModel::saveReview($u1, $comicId, 'recommended', 10, 'Masterpiece!', array('Art Bagus'), false);
    assert_false($r1Updated['is_new'], 'Second save updates existing review');
    assert_same($r1['id'], $r1Updated['id'], 'Same review ID maintained');
    assert_same(25, social_test_get_user_xp($u1), 'Updating review does not double XP');

    // Second user adds mixed review score 6
    $r2 = ReviewCommentModel::saveReview($u2, $comicId, 'mixed', 6, 'Lumayan tapi lambat.', array('Art Bagus', 'Dunia Luas'), true);
    assert_true($r2['is_spoiler'], 'Spoiler flag stored');

    // Rating on comics table recalculated: (10 + 6) / 2 = 8.00
    $comicRow = ComicModel::getById($comicId);
    assert_equals(8.0, (float) $comicRow['avg_rating'], 'comics.avg_rating recalculated to 8.00');
    assert_same(2, (int) $comicRow['rating_count'], 'comics.rating_count is 2');

    // Review helpful votes
    $voteYes = ReviewCommentModel::voteReviewHelpful($r1['id'], $u2, true);
    assert_same(1, $voteYes['helpful_yes'], 'Helpful yes is 1');
    assert_same(0, $voteYes['helpful_no'], 'Helpful no is 0');
    assert_same(true, $voteYes['user_vote'], 'User vote is true');
    $voteFlip = ReviewCommentModel::voteReviewHelpful($r1['id'], $u2, false);
    assert_same(0, $voteFlip['helpful_yes'], 'Flipped helpful yes to 0');
    assert_same(1, $voteFlip['helpful_no'], 'Flipped helpful no to 1');
    assert_same(false, $voteFlip['user_vote'], 'User vote is false');
    // Vote yes on r2 so r2 becomes top_review
    ReviewCommentModel::voteReviewHelpful($r2['id'], $u1, true);

    // Verdict summary
    $summary = ReviewCommentModel::getVerdictSummary($comicId);
    assert_same(2, $summary['total'], '2 total reviews');
    assert_same(1, $summary['recommended_count'], '1 recommended');
    assert_same(1, $summary['mixed_count'], '1 mixed');
    assert_same(0, $summary['not_recommended_count'], '0 not_recommended');
    assert_equals(50.0, $summary['positive_percent'], '50% positive');
    assert_same(1, $summary['score_distribution'][10], 'Score 10 has 1 review');
    assert_same(1, $summary['score_distribution'][6], 'Score 6 has 1 review');
    assert_same(0, $summary['score_distribution'][1], 'Score 1 initialized to 0');
    assert_same(2, $summary['top_praise_tags']['Art Bagus'], 'Art Bagus counted twice');
    assert_same($r2['id'], $summary['top_review']['id'], 'Review with highest helpful score is top_review');

    // listReviews filter & sort
    $recOnly = ReviewCommentModel::listReviews($comicId, 'recommended', 'helpful', 1, 10, $u2);
    assert_same(1, $recOnly['total'], 'Filter recommended returns 1');
    assert_same(false, $recOnly['items'][0]['user_vote'], 'Viewer vote hydrated on listReviews');

    // Comments: validation, spoiler auto-detection, reply notification, votes
    assert_throws(InvalidArgumentException::class, static function () use ($u1, $comicId): void {
        ReviewCommentModel::addComment($u1, 'unknown', $comicId, 'Hai');
    }, 'Invalid comment target type rejected');

    $parentId = ReviewCommentModel::addComment($u1, 'comic', $comicId, 'Menurutku endingnya ||bakal sedih banget|| nih!');
    assert_same(30, social_test_get_user_xp($u1), 'Comment awards +5 XP');

    // Reply by u3 to u1
    $replyId = ReviewCommentModel::addComment($u3, 'comic', $comicId, 'Setuju banget!');
    // Actually pass parentId properly in another reply
    $nestedReplyId = ReviewCommentModel::addComment($u3, 'comic', $comicId, 'Wah iya bener!', $parentId);
    assert_true($nestedReplyId > $replyId, 'Nested reply created');

    // u1 gets community reply notification
    $u1Unread = NotificationModel::getUnreadCounts($u1);
    assert_same(1, $u1Unread['community'], 'Parent comment owner notified on reply');

    // Vote on parent comment (like, dislike, cancel)
    $cv1 = ReviewCommentModel::voteComment($parentId, $u2, 1);
    assert_same(1, $cv1['likes_count'], 'Likes count 1');
    assert_same(0, $cv1['dislikes_count'], 'Dislikes count 0');
    assert_same(1, $cv1['user_vote'], 'Vote 1');

    $cv2 = ReviewCommentModel::voteComment($parentId, $u3, -1);
    assert_same(1, $cv2['likes_count'], 'Likes still 1');
    assert_same(1, $cv2['dislikes_count'], 'Dislikes now 1');

    $cvCancel = ReviewCommentModel::voteComment($parentId, $u2, 0);
    assert_same(0, $cvCancel['likes_count'], 'Like canceled to 0');
    assert_same(1, $cvCancel['dislikes_count'], 'Dislike remains 1');
    assert_same(0, $cvCancel['user_vote'], 'Vote reset to 0');

    // List comments with nested replies & spoiler detection
    $listed = ReviewCommentModel::listComments('comic', $comicId, 'best', 1, 20, $u3);
    assert_same(2, $listed['total'], '2 top-level comments');
    $foundParent = null;
    foreach ($listed['items'] as $item) {
        if ((int) $item['id'] === $parentId) {
            $foundParent = $item;
        }
    }
    assert_not_null($foundParent, 'Parent comment present');
    assert_true($foundParent['has_spoiler'], '||...|| auto-detected as has_spoiler = true');
    assert_same(-1, $foundParent['user_vote'], 'Viewer vote -1 hydrated');
    assert_same(1, count($foundParent['replies']), 'Nested reply attached');
    assert_same($nestedReplyId, $foundParent['replies'][0]['id'], 'Correct nested reply ID');
    assert_false($foundParent['replies'][0]['has_spoiler'], 'Plain reply has_spoiler = false');
}

function test_social_community_posts_announcement_guard_poll_and_votes(): void
{
    social_test_load();
    social_test_reset_db();

    $user = social_test_insert_user('warga', 'warga@example.test', 'user');
    $voter = social_test_insert_user('voter', 'voter@example.test', 'user');
    $admin = social_test_insert_user('boss', 'boss@example.test', 'super_admin');
    $comicId = social_test_insert_comic('teori-komik', 'Teori Komik', 'manga');

    // Regular user CANNOT create announcement
    assert_throws(InvalidArgumentException::class, static function () use ($user): void {
        CommunityModel::createPost($user, 'announcement', 'Palsu', 'Isi palsu', null, null, false);
    }, 'Announcement blocked when allowAnnouncement=false');

    // Invalid category rejected
    assert_throws(InvalidArgumentException::class, static function () use ($user): void {
        CommunityModel::createPost($user, 'ngawur', 'Judul', 'Isi');
    }, 'Invalid category rejected');

    // Poll validation requires >= 2 options
    assert_throws(InvalidArgumentException::class, static function () use ($user): void {
        CommunityModel::createPost($user, 'question', 'Tanya', 'Isi', null, array(
            'question' => 'Pilih mana?',
            'options' => array('Cuma satu'),
        ));
    }, 'Poll with <2 options rejected');

    // Super admin creates announcement (no XP awarded for admin announcement)
    $annId = CommunityModel::createPost($admin, 'announcement', 'Pemeliharaan Server', 'Jadwal malam ini', null, null, true);
    assert_true($annId > 0, 'Super admin announcement created');
    assert_same(0, social_test_get_user_xp($admin), 'Admin announcement does not award XP');

    // Regular user creates theory post with linked comic & poll
    $postId = CommunityModel::createPost(
        $user,
        'theory',
        'Siapa Pengkhianat Sebenarnya?',
        'Mari diskusi teori terbaru!',
        $comicId,
        array(
            'question' => 'Siapa pelakunya?',
            'options' => array('Tokoh A', 'Tokoh B', 'Tokoh C'),
        )
    );
    assert_true($postId > 0, 'Theory post created');
    assert_same(15, social_test_get_user_xp($user), 'Community post grants +15 XP');

    // Pinned post always sorts first regardless of sort mode
    $pinnedId = CommunityModel::createPost($user, 'general', 'Aturan Forum', 'Baca dulu ya.');
    db()->prepare('UPDATE community_posts SET is_pinned = 1 WHERE id = :id')->execute(array(':id' => $pinnedId));

    $posts = CommunityModel::listPosts('all', '', 'hot', 1, 15, $voter);
    assert_same(3, $posts['total'], '3 total posts');
    assert_same($pinnedId, $posts['items'][0]['id'], 'Pinned post always first');

    $counts = CommunityModel::getCategoryCounts();
    assert_same(3, $counts['all'], 'All count is 3');
    assert_same(1, $counts['announcement'], 'Announcement count 1');
    assert_same(1, $counts['theory'], 'Theory count 1');
    assert_same(1, $counts['general'], 'General count 1');
    assert_same(0, $counts['feedback'], 'Feedback count 0');

    // Post detail includes comic_preview & poll
    $detail = CommunityModel::getPostDetail($postId, $user);
    assert_not_null($detail, 'Post detail found');
    assert_same('teori-komik', $detail['comic_preview']['slug'], 'Comic preview attached');
    assert_not_null($detail['poll'], 'Poll attached');
    assert_same(3, count($detail['poll']['options']), '3 poll options');
    assert_null($detail['poll']['viewer_voted_option_id'], 'No vote yet');

    $pollId = $detail['poll']['id'];
    $optA = $detail['poll']['options'][0]['id'];
    $optB = $detail['poll']['options'][1]['id'];

    // Option belonging to different poll rejected
    $otherPost = CommunityModel::createPost($user, 'question', 'Poll Lain', 'Cek', null, array(
        'question' => 'Ya/Tidak?',
        'options' => array('Ya', 'Tidak'),
    ));
    $otherDetail = CommunityModel::getPostDetail($otherPost, $user);
    $foreignOpt = $otherDetail['poll']['options'][0]['id'];
    assert_throws(InvalidArgumentException::class, static function () use ($pollId, $user, $foreignOpt): void {
        CommunityModel::votePoll($pollId, $user, $foreignOpt);
    }, 'Foreign option ID rejected');

    // Vote on poll: 1st vote = 100%, duplicate rejected, 2nd user splits 50%/50%
    $vp1 = CommunityModel::votePoll($pollId, $user, $optA);
    assert_same(1, $vp1['total_votes'], 'Total votes 1');
    assert_equals(100.0, $vp1['options'][0]['percent'], 'Option A is 100%');
    assert_same($optA, $vp1['viewer_voted_option_id'], 'Viewer voted option A');

    assert_throws(RuntimeException::class, static function () use ($pollId, $user, $optB): void {
        CommunityModel::votePoll($pollId, $user, $optB);
    }, 'Double poll vote rejected');

    $vp2 = CommunityModel::votePoll($pollId, $voter, $optB);
    assert_same(2, $vp2['total_votes'], 'Total votes 2');
    assert_equals(50.0, $vp2['options'][0]['percent'], 'Option A is 50%');
    assert_equals(50.0, $vp2['options'][1]['percent'], 'Option B is 50%');
    assert_equals(0.0, $vp2['options'][2]['percent'], 'Option C is 0%');

    // Vote post (upvote, downvote, cancel)
    $pvUp = CommunityModel::votePost($postId, $voter, 1);
    assert_same(1, $pvUp['upvotes_count'], 'Post upvotes 1');
    assert_same(1, $pvUp['user_vote'], 'User vote 1');
    $pvDown = CommunityModel::votePost($postId, $voter, -1);
    assert_same(-1, $pvDown['upvotes_count'], 'Post upvotes -1 after flip');
    $pvZero = CommunityModel::votePost($postId, $voter, 0);
    assert_same(0, $pvZero['upvotes_count'], 'Post upvotes 0 after cancel');

    // Commenting on community post updates comments_count & notifies post author
    ReviewCommentModel::addComment($voter, 'post', $postId, 'Teori yang mantap!');
    $afterComment = CommunityModel::getPostDetail($postId, $user);
    assert_same(1, $afterComment['comments_count'], 'community_posts.comments_count incremented');
    $authorUnread = NotificationModel::getUnreadCounts($user);
    // 1 announcement unread + 1 reply/comment notification
    assert_same(2, $authorUnread['community'], 'Post author has 1 comment notif + 1 unread announcement');
}

function test_social_notifications_chapter_filter_and_global_announcements(): void
{
    social_test_load();
    social_test_reset_db();

    $admin = social_test_insert_user('super', 'super@example.test', 'super_admin');
    $enabledUser = social_test_insert_user('aktif', 'aktif@example.test');
    $mutedUser = social_test_insert_user('bisu', 'bisu@example.test');
    $stranger = social_test_insert_user('asing', 'asing@example.test');

    $comicId = social_test_insert_comic('komik-notif', 'Komik Notif', 'manga');
    $chapterId = social_test_insert_chapter($comicId, 12.5, 'Puncak');

    // Follow: enabledUser with notify_enabled = 1, mutedUser with notify_enabled = 0
    $insFollow = db()->prepare(
        'INSERT INTO user_follows (user_id, comic_id, folder_status, notify_enabled) VALUES (:u, :c, :f, :n)'
    );
    $insFollow->execute(array(':u' => $enabledUser, ':c' => $comicId, ':f' => 'reading', ':n' => 1));
    $insFollow->execute(array(':u' => $mutedUser, ':c' => $comicId, ':f' => 'reading', ':n' => 0));

    $sentCount = NotificationModel::notifyChapterPublished($comicId, $chapterId, 'Komik Notif', 12.5, '/uploads/covers/komik-notif.webp');
    assert_same(1, $sentCount, 'Only follower with notify_enabled = 1 receives chapter notification');

    // Check unread counts before any announcement
    $enCounts = NotificationModel::getUnreadCounts($enabledUser);
    assert_same(1, $enCounts['comic'], 'Enabled follower has 1 comic notif');
    assert_same(0, $enCounts['community'], 'No community notif yet');
    assert_same(1, $enCounts['total'], 'Total 1');

    $mutedCounts = NotificationModel::getUnreadCounts($mutedUser);
    assert_same(0, $mutedCounts['comic'], 'Muted follower has 0 comic notif');

    $enComicList = NotificationModel::listNotifications($enabledUser, 'comic', true, 10);
    assert_same(1, count($enComicList), '1 unread comic notification');
    assert_contains('12.5', $enComicList[0]['subtitle'], 'Chapter decimal formatted in subtitle');

    // Super Admin creates global announcement
    $annId = CommunityModel::createPost($admin, 'announcement', 'Rilis Iro Komik v1', 'Selamat membaca!', null, null, true);
    NotificationModel::notifyUser($enabledUser, 'community', 'Balasan', 'Ada balasan baru', 'community.php?post=99');

    // Announcement automatically appears as unread for every user
    $enAfter = NotificationModel::getUnreadCounts($enabledUser);
    assert_same(1, $enAfter['comic'], 'Still 1 comic unread');
    assert_same(2, $enAfter['community'], '1 community notif + 1 unread announcement');
    assert_same(3, $enAfter['total'], 'Total 3');

    $strangerAfter = NotificationModel::getUnreadCounts($stranger);
    assert_same(0, $strangerAfter['comic'], 'Stranger has 0 comic notif');
    assert_same(1, $strangerAfter['community'], 'Stranger sees 1 unread global announcement');

    // Combined list for community tab
    $commList = NotificationModel::listNotifications($enabledUser, 'community', false, 20);
    assert_same(2, count($commList), '2 entries in community tab (notif + announcement)');
    $hasAnn = false;
    foreach ($commList as $entry) {
        if ($entry['is_announcement'] && (int) $entry['id'] === $annId) {
            $hasAnn = true;
            assert_false($entry['is_read'], 'Announcement initially unread');
        }
    }
    assert_true($hasAnn, 'Global announcement present in community notification list');

    // markOneRead on announcement only marks for stranger
    NotificationModel::markOneRead($stranger, $annId, true);
    assert_same(0, NotificationModel::getUnreadCounts($stranger)['community'], 'Stranger announcement marked read');
    assert_same(2, NotificationModel::getUnreadCounts($enabledUser)['community'], 'Enabled user still has announcement unread');

    // markAllRead for community tab only clears community + announcements, keeps comic unread
    NotificationModel::markAllRead($enabledUser, 'community');
    $afterCommRead = NotificationModel::getUnreadCounts($enabledUser);
    assert_same(1, $afterCommRead['comic'], 'Comic notification stays unread');
    assert_same(0, $afterCommRead['community'], 'Community notif and announcement cleared');
    assert_same(0, count(NotificationModel::listNotifications($enabledUser, 'community', true, 20)), 'No unread community items left');

    // markAllRead(null) clears remaining comic notif
    NotificationModel::markAllRead($enabledUser, null);
    assert_same(0, NotificationModel::getUnreadCounts($enabledUser)['total'], 'All notifications read');
}

function test_social_fix_round_1_guards_routes_and_cleanup(): void
{
    social_test_load();
    social_test_reset_db();

    $owner = social_test_insert_user('pemilik', 'pemilik@example.test');
    $other = social_test_insert_user('lain', 'lain@example.test');
    $admin = social_test_insert_user('adm', 'adm@example.test', 'super_admin');
    $comicId = social_test_insert_comic('komik-fix', 'Komik Fix', 'manga');
    $chapterId = social_test_insert_chapter($comicId, 3.0, 'Tiga');

    // 1. Private vs public collection comments visibility + delete orphan cleanup
    $privColId = CollectionModel::create($owner, 'Privat Rahasia', 'Rahasia', false);
    $pubColId = CollectionModel::create($owner, 'Publik Terbuka', 'Untuk umum', true);

    assert_throws(RuntimeException::class, static function () use ($other, $privColId): void {
        ReviewCommentModel::addComment($other, 'collection', $privColId, 'Mencoba akses privat');
    }, 'Non-owner cannot comment on private collection');

    $privCommentId = ReviewCommentModel::addComment($owner, 'collection', $privColId, 'Catatan pemilik');
    $pubCommentId = ReviewCommentModel::addComment($other, 'collection', $pubColId, 'Keren koleksinya!');

    assert_same(0, ReviewCommentModel::listComments('collection', $privColId, 'best', 1, 20, null)['total'], 'Guest cannot read private collection comments');
    assert_same(0, ReviewCommentModel::listComments('collection', $privColId, 'best', 1, 20, $other)['total'], 'Non-owner cannot read private collection comments');
    assert_same(1, ReviewCommentModel::listComments('collection', $privColId, 'best', 1, 20, $owner)['total'], 'Owner can read private collection comments');
    assert_same($privCommentId, ReviewCommentModel::listComments('collection', $privColId, 'best', 1, 20, $owner)['items'][0]['id'], 'Exact private comment returned to owner');
    assert_same(1, ReviewCommentModel::listComments('collection', $pubColId, 'best', 1, 20, null)['total'], 'Guest can read public collection comments');
    assert_same($pubCommentId, ReviewCommentModel::listComments('collection', $pubColId, 'best', 1, 20, null)['items'][0]['id'], 'Exact public comment returned to guest');
    assert_same(0, ReviewCommentModel::listComments('collection', 999999, 'best', 1, 20, $owner)['total'], 'Missing collection returns empty comments');

    // Verify listByUser('mine') and hiding newly-privatized collections in listByUser('liked')
    $mineList = CollectionModel::listByUser($owner, 'mine', '');
    assert_same(2, count($mineList), 'Owner mine tab lists both public and private collections');

    CollectionModel::toggleLike($pubColId, $other);
    assert_same(1, count(CollectionModel::listByUser($other, 'liked', '')), 'Liked public collection appears before privatization');

    // Verify notification route uses collections.php?id=
    $ownerNotifs = NotificationModel::listNotifications($owner, 'community', false, 10);
    assert_contains('collections.php?id=' . $pubColId, $ownerNotifs[0]['link_url'], 'Collection like notification uses collections.php route');

    CollectionModel::update($pubColId, $owner, 'Publik Terbuka', 'Sekarang privat', false);
    assert_same(0, count(CollectionModel::listByUser($other, 'liked', '')), 'Newly-privatized collection hidden from other user liked tab');

    // Deleting collection cleans up orphan polymorphic comments
    assert_true(CollectionModel::delete($pubColId, $owner), 'Owner deletes collection');
    $orphanStmt = db()->prepare('SELECT COUNT(*) FROM comments WHERE target_type = :t AND target_id = :id');
    $orphanStmt->execute(array(':t' => 'collection', ':id' => $pubColId));
    assert_same(0, (int) $orphanStmt->fetchColumn(), 'Orphan collection comments cleaned up on delete');

    // 2. Locked post comment rejection + reply-to-post-author notification deduplication
    $postId = CommunityModel::createPost($owner, 'general', 'Diskusi Deduplikasi', 'Isi diskusi');
    $ownerParentCommentId = ReviewCommentModel::addComment($owner, 'post', $postId, 'Komentar penulis sendiri');
    NotificationModel::markAllRead($owner, null);

    $replyToAuthorCommentId = ReviewCommentModel::addComment($other, 'post', $postId, 'Balasan untuk penulis', $ownerParentCommentId);
    assert_true($replyToAuthorCommentId > 0, 'Reply created on post');
    $ownerAfterReply = NotificationModel::getUnreadCounts($owner);
    assert_same(1, $ownerAfterReply['community'], 'Replying to post author comment sends only 1 deduplicated notification');

    db()->prepare('UPDATE community_posts SET is_locked = 1 WHERE id = :id')->execute(array(':id' => $postId));
    assert_throws(RuntimeException::class, static function () use ($other, $postId): void {
        ReviewCommentModel::addComment($other, 'post', $postId, 'Coba komentar saat terkunci');
    }, 'Locked community post rejects new comments');

    // 3. Chapter link route alignment (read.php?chapter_id=) + sanitizeUrl control-char stripping
    db()->prepare('INSERT INTO user_follows (user_id, comic_id, folder_status, notify_enabled) VALUES (:u, :c, :f, 1)')
        ->execute(array(':u' => $other, ':c' => $comicId, ':f' => 'reading'));
    NotificationModel::notifyChapterPublished($comicId, $chapterId, 'Komik Fix', 3.0, '/uploads/covers/komik-fix.webp');
    $otherComicNotifs = NotificationModel::listNotifications($other, 'comic', false, 10);
    assert_contains('read.php?chapter_id=' . $chapterId, $otherComicNotifs[0]['link_url'], 'Chapter notification uses read.php route');

    $dirtyNotifId = NotificationModel::notifyUser($other, 'community', 'Uji Sanitize', 'Kontrol char', "read.php?\tchapter_id=7\r\n");
    $otherCommNotifs = NotificationModel::listNotifications($other, 'community', false, 10);
    $dirtyLink = '';
    foreach ($otherCommNotifs as $n) {
        if ((int) $n['id'] === $dirtyNotifId && !$n['is_announcement']) {
            $dirtyLink = $n['link_url'];
        }
    }
    assert_same('read.php?chapter_id=7', $dirtyLink, 'Control characters stripped from notification link URL');

    // 4. Notification markOneRead cross-user isolation, non-announcement rejection & markAllRead('comic')
    $annId = CommunityModel::createPost($admin, 'announcement', 'Info Baru', 'Pengumuman resmi', null, null, true);

    // Owner tries to mark $other's notification read
    NotificationModel::markOneRead($owner, $dirtyNotifId, false);
    assert_same(2, NotificationModel::getUnreadCounts($other)['community'], 'Cross-user markOneRead does not affect target user');

    // Trying to mark a normal post as announcement read does not create announcement_reads row
    NotificationModel::markOneRead($other, $postId, true);
    $annReadChk = db()->prepare('SELECT COUNT(*) FROM announcement_reads WHERE post_id = :pid AND user_id = :uid');
    $annReadChk->execute(array(':pid' => $postId, ':uid' => $other));
    assert_same(0, (int) $annReadChk->fetchColumn(), 'Non-announcement post ID rejected by markOneRead');

    // markAllRead($other, 'comic') clears comic notif while preserving unread community & announcement
    NotificationModel::markAllRead($other, 'comic');
    $afterComicRead = NotificationModel::getUnreadCounts($other);
    assert_same(0, $afterComicRead['comic'], 'Comic notifications cleared by markAllRead(comic)');
    assert_same(2, $afterComicRead['community'], 'Community notification and announcement remain unread');

    // Sanity check real announcement still unread
    $annList = NotificationModel::listNotifications($other, 'community', true, 10);
    $foundAnn = false;
    foreach ($annList as $entry) {
        if ($entry['is_announcement'] && (int) $entry['id'] === $annId) {
            $foundAnn = true;
        }
    }
    assert_true($foundAnn, 'Announcement remains unread after markAllRead(comic)');
}
