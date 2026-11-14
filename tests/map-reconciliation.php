<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/src/Database.php';
require_once __DIR__ . '/../app/src/OrganizationRepository.php';
require_once __DIR__ . '/../app/src/ChapterRefreshService.php';

$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$db = (new Database(':memory:'))->connection();
$repository = new OrganizationRepository($db);
$rows = [
    ['orgId'=>1, 'cmsSecurityHash'=>'one', 'orgType'=>'CHAPTER', 'latitude'=>50, 'longitude'=>7],
    ['orgId'=>2, 'cmsSecurityHash'=>'two', 'orgType'=>'CHAPTER', 'latitude'=>50, 'longitude'=>7],
];
$repository->upsertMapOrganizations($rows, true);
foreach ([1,2] as $id) $repository->saveDetails($id, ['chapterName'=>'Test '.$id, 'meetingDay'=>'Montag', 'meetingTime'=>'07:00', 'memberCount'=>23]);
$db->exec("UPDATE organizations SET details_loaded_at='2020-01-01T00:00:00Z'");
$slug = $repository->find(2)['shortLinkSlug'];
$repository->upsertMapOrganizations([$rows[0]], true);
$check($repository->findByShortLinkSlug($slug) === null, 'Kurzlink zeigt keine inaktive Organisation.');
$check(!$repository->find(2)['active'], 'Fehlende Organisation wird inaktiv.');
$check($repository->find(2)['memberCount'] === 23 && $repository->find(2)['shortLinkSlug'] === $slug, 'Details und Kurzlink bleiben erhalten.');
$check($repository->searchableChapterCount() === 1 && count($repository->searchableChapters()) === 1, 'Suche blendet inaktive Organisationen aus.');
$check(count($repository->representationOrganizations()) === 1, 'Chapterauswahl blendet inaktive Organisationen aus.');
$check(!$repository->isAutomaticDueChapter(2, 1) && !$repository->isStaleLoadedChapter(2, 1), 'Inaktive Organisation ist nicht fällig.');
$check(array_column($repository->findAutomaticDueChapters(1, 10), 'orgId') === [1], 'Worker ignoriert inaktive Organisation.');
$service = new ChapterRefreshService($repository, new AutomationRepository($db));
$check($service->refresh(2, 'manual', null, true)['reason'] === 'inactive', 'Auch erzwungener Abruf überspringt inaktive Organisation ohne HTTP.');
foreach ([[], [['orgId'=>null]], [$rows[0], $rows[0]]] as $invalid) {
    try { $repository->upsertMapOrganizations($invalid, true); throw new LogicException('Ungültiger Snapshot akzeptiert.'); }
    catch (RuntimeException) {}
    $check($repository->find(1)['active'], 'Ungültiger Snapshot verändert Aktivstatus nicht.');
}
$db->exec("CREATE TRIGGER reject_map BEFORE UPDATE ON organizations WHEN NEW.org_id=1 AND NEW.active=1 BEGIN SELECT RAISE(ABORT, 'test failure'); END");
try { $repository->upsertMapOrganizations($rows, true); throw new LogicException('Speicherfehler erwartet.'); }
catch (PDOException) {}
$check($repository->find(1)['active'] && !$repository->find(2)['active'], 'Speicherfehler rollt Aktivstatus vollständig zurück.');
$db->exec('DROP TRIGGER reject_map');
$repository->upsertMapOrganizations($rows, true);
$check($repository->find(2)['active'] && $repository->searchableChapterCount() === 2, 'Wiederkehrende Organisation wird reaktiviert.');
echo "Map reconciliation OK\n";
