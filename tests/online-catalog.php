<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/online_catalog.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$checks=0; $created=false; $server=null; $failed=0;
function online_check(bool $pass,string $label): void { global $checks; $checks++; if (!$pass) { throw new RuntimeException('FAIL: '.$label); } }
function online_reject(callable $call,string $label): void { try { $call(); } catch (Throwable $e) { online_check(true,$label); return; } online_check(false,$label); }
function online_entity(string $id,string $name,string $type,array $extra=[]): array {
    $claim=static fn($value)=>[['mainsnak'=>['datavalue'=>['value'=>$value]]]];
    return ['id'=>$id,'labels'=>['en'=>['value'=>$name]],'descriptions'=>['en'=>['value'=>$type==='Q5'?'actor':'2024 film']],
        'claims'=>['P31'=>$claim(['id'=>$type])]+$extra];
}
try {
    $server=new mysqli(getenv('OMDB_TEST_DB_SERVER')?:'127.0.0.1',getenv('OMDB_TEST_DB_USER')?:'root',getenv('OMDB_TEST_DB_PASSWORD')?:'');
    $name='omdb_online_'.bin2hex(random_bytes(8)).'_test';
    $server->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $created=true;
    $db=new mysqli(getenv('OMDB_TEST_DB_SERVER')?:'127.0.0.1',getenv('OMDB_TEST_DB_USER')?:'root',getenv('OMDB_TEST_DB_PASSWORD')?:'',$name);
    $db->set_charset('utf8mb4'); $db->multi_query(file_get_contents(dirname(__DIR__).'/sql/schema.sql'));
    do { if ($row=$db->store_result()) { $row->free(); } } while ($db->more_results()&&$db->next_result());
    $_SESSION=['user_id'=>1,'username'=>'online-fixture@example.invalid','role'=>'ADMIN','csrf_token'=>bin2hex(random_bytes(32))];
    $_SERVER['REQUEST_METHOD']='POST'; $_POST=['csrf_token'=>$_SESSION['csrf_token']];
    $claim=static fn($v)=>[['mainsnak'=>['datavalue'=>['value'=>$v]]]];
    $entities=[
        'Q101'=>online_entity('Q101',"Provider O'Neil <Film>",'Q11424',['P577'=>$claim(['time'=>'+2024-01-01T00:00:00Z','precision'=>11]),'P57'=>$claim(['id'=>'Q102']),'P161'=>$claim(['id'=>'Q103'])]),
        'Q102'=>online_entity('Q102','Source Director','Q5'),
        'Q103'=>online_entity('Q103','Source Actor','Q5'),
        'Q104'=>online_entity('Q104','Unrelated game','Q7889'),
    ];
    $entities['Q104']['descriptions']['en']['value']='video game';
    $recording=['id'=>'11111111-1111-4111-8111-111111111111','title'=>'Source Song','artist-credit'=>[
        ['artist'=>['id'=>'22222222-2222-4222-8222-222222222222','name'=>'Source Musician']]],'first-release-date'=>'2024-01-01'];
    $transport=static function($provider,$path,$params) use($entities,$recording): array {
        if ($provider==='musicbrainz') { return str_contains($path,'/')?$recording:['recordings'=>[$recording]]; }
        if (($params['action']??'')==='wbsearchentities') { return ['search'=>[['id'=>'Q104'],['id'=>'Q101'],['id'=>'Q102']]]; }
        return ['entities'=>array_intersect_key($entities,array_flip(explode('|',$params['ids'])))];
    };
    online_check(online_schema_ready($db),'Source-tracking schema is installed');
    foreach ([null,[], 'book','MOVIE'] as $bad) { online_reject(static fn()=>online_kind($bad),'Invalid kinds rejected'); }
    foreach ([[],str_repeat('a',181)] as $bad) { online_reject(static fn()=>online_text($bad),'Invalid search text rejected'); }
    online_reject(static fn()=>online_search('movie','a','',$transport),'Short query rejected');
    foreach (['https://localhost/','Q1/../../config','Q0','Q1?x=1'] as $bad) { online_reject(static fn()=>online_source_url('wikidata','movie',$bad),'Source IDs cannot become URLs or paths'); }
    online_reject(static fn()=>online_source_url('other','movie','Q101'),'Unknown providers rejected');
    online_reject(static fn()=>online_http('musicbrainz','../../users',[],$transport),'Provider paths restricted');
    $movies=online_search('movie','source','',$transport);
    online_check(count($movies)===1&&$movies[0]['external_id']==='Q101','Movie search excludes games and people');
    $people=online_search('person','source','',$transport);
    online_check(count($people)===1&&$people[0]['external_id']==='Q102','Person search accepts human entities only');
    $movie=online_details('wikidata','movie','Q101',$transport);
    online_check($movie['year']==='2024'&&count($movie['credits'])===2,'Canonical movie preview includes year, director and cast');
    online_check($movie['credits'][1]['role']==='Cast','A source cast claim does not invent leading or supporting billing');
    online_reject(static fn()=>online_details('wikidata','person','Q101',$transport),'Wrong source type cannot be previewed');
    $songs=online_search('song','Source Song','Source Musician',$transport);
    online_check(count($songs)===1&&$songs[0]['credits'][0]['role']==='Performer','Song results retain the recording and performer identity');
    $song=online_details('musicbrainz','song',$recording['id'],$transport);
    online_check($song['name']==='Source Song','Song preview reloads canonical details');
    $result=online_import($db,$movie,['name'=>$movie['name'],'year'=>2024,'include_credits'=>'1']);
    online_check($result['new']&&$result['credits_added']===2,'Movie import creates parent and related credits together');
    online_check((int)$db->query('SELECT COUNT(*) FROM movies')->fetch_row()[0]===1,'Exactly one movie created');
    online_check((int)$db->query('SELECT COUNT(*) FROM movie_numbers')->fetch_row()[0]===1,'Derived numbers created');
    online_check((int)$db->query('SELECT COUNT(*) FROM people')->fetch_row()[0]===2,'Both contributors created');
    online_check((int)$db->query('SELECT COUNT(*) FROM catalog_sources')->fetch_row()[0]===3,'Every imported entity has provenance');
    $again=online_import($db,$movie,['name'=>'User supplied change','year'=>2026,'include_credits'=>'1']);
    online_check($again['already']&&$again['id']===$result['id'],'Repeated source import is idempotent');
    online_check($db->query('SELECT native_name FROM movies')->fetch_row()[0]===$movie['name'],'Repeated import never overwrites a local title');
    $db->query("INSERT INTO people (stage_name,first_name,middle_name,last_name,gender,image_name) VALUES ('Existing Person','','','','','')");
    $person=online_entity('Q105','Existing Person','Q5'); $person=online_wikidata_record($person,'person');
    $before=(int)$db->query('SELECT COUNT(*) FROM people')->fetch_row()[0];
    $reused=online_import($db,$person,['name'=>'Existing Person']);
    online_check(!$reused['new']&&(int)$db->query('SELECT COUNT(*) FROM people')->fetch_row()[0]===$before,'One unambiguous existing person is reused');
    $songResult=online_import($db,$song,['name'=>'Source Song','include_credits'=>'1']);
    online_check($songResult['new']&&$songResult['credits_added']===1,'Song import includes its performer');
    online_check($db->query('SELECT lyrics FROM songs')->fetch_row()[0]==='','Song import does not fabricate lyrics');
    online_check(online_import($db,$song,['name'=>'Source Song'])['already'],'Recording IDs prevent repeated song imports');
    $before=(int)$db->query('SELECT COUNT(*) FROM movies')->fetch_row()[0];
    $bad=$movie; $bad['external_id']='Q106'; $bad['name']='Rollback Movie'; $bad['credits'][0]['role']='Invalid';
    online_reject(static fn()=>online_import($db,$bad,['name'=>'Rollback Movie','year'=>2024,'include_credits'=>1]),'Bad later credit aborts whole import');
    online_check((int)$db->query('SELECT COUNT(*) FROM movies')->fetch_row()[0]===$before,'Rollback leaves no partial movie');
    online_check((int)$db->query("SELECT COUNT(*) FROM catalog_sources WHERE external_id='Q106'")->fetch_row()[0]===0,'Rollback leaves no partial source mapping');
    online_reject(static fn()=>online_import($db,$movie,['name'=>'Valid','year'=>'not-year']),'Invalid reviewed year rejected');
    online_reject(static fn()=>online_import($db,$song,['name'=>str_repeat('x',21)]),'Overlong local song label rejected');
    $_SESSION['role']='USER';
    // Guards exit, so web authorization is exercised by the HTTP security suite.
    $_SESSION['role']='ADMIN';
    db_query($db,'DELETE FROM movies WHERE movie_id=?',[$result['id']]);
    online_check((int)$db->query("SELECT COUNT(*) FROM catalog_sources WHERE kind='movie'")->fetch_row()[0]===0,'Movie deletion cascades to source identity');
    online_check((int)$db->query('SELECT COUNT(*) FROM people')->fetch_row()[0]>0,'Deleting sourced movie preserves people');
    $new=online_import($db,$movie,['name'=>$movie['name'],'year'=>2024]);
    online_check($new['new']&&$new['id']!==$result['id'],'A deleted source can be imported again without a dangling identity');
    $db->close();
    echo json_encode(['passed'=>$checks,'failed'=>0],JSON_PRETTY_PRINT),PHP_EOL;
} catch (Throwable $failure) { fwrite(STDERR,(string)$failure.PHP_EOL); $failed=1; }
finally { if ($created&&preg_match('/^omdb_online_[a-f0-9]{16}_test$/D',$name)) { $server->query("DROP DATABASE `$name`"); } }
exit($failed);
