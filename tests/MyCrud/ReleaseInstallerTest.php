<?php

declare(strict_types=1);
namespace Tests\MyCrud;

use App\Libraries\MyCrud\Updates\ReleaseInstaller;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class ReleaseInstallerTest extends TestCase
{
    private string $dir;
    private string $root;
    private string $base;
    private string $target;
    private const FILE = 'app/Libraries/MyCrud/Example.php';
    protected function setUp(): void
    {
        $this->dir=sys_get_temp_dir().'/installer-test-'.bin2hex(random_bytes(8));
        $this->root=$this->dir.'/app';mkdir($this->root,0700,true);
        $this->base=$this->zip('1.0.0',[self::FILE=>'old']);
        $this->target=$this->zip('1.0.1',[self::FILE=>'new','app/Commands/MyCrudNew.php'=>'added']);
        $this->put('VERSION','1.0.0');
        $this->put('app/Libraries/MyCrud/MyCrudVersion.php',"<?php const VERSION = '1.0.0';");
        $this->put(self::FILE,'old');
        $this->put('.env','private');
        $this->put('app/MyCrudConfig/Domain/choice.json','personal');
        $this->put('app/Models/FilmModel.php','generated');
    }
    protected function tearDown(): void
    {
        foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }
    private function put(string $path,string $content): void
    {
        $path=$this->root.'/'.$path;
        if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);
        file_put_contents($path,$content);
    }
    private function zip(string $version,array $files): string
    {
        $path=$this->dir.'/'.bin2hex(random_bytes(6)).'.zip';
        $zip=new ZipArchive();$zip->open($path,ZipArchive::CREATE);
        $files += ['VERSION'=>$version,'app/Libraries/MyCrud/MyCrudVersion.php'=>"<?php const VERSION = '$version';",'composer.json'=>'{}'];
        foreach($files as $name=>$content)$zip->addFromString('repo/'.$name,$content);
        $zip->close();return $path;
    }
    public function testPreviewInstallAndStandaloneRollbackPreserveApplicationFiles(): void
    {
        $installer=new ReleaseInstaller($this->root);
        $plan=$installer->plan($this->base,$this->target,'1.0.0','1.0.1');
        self::assertSame([],$plan['conflicts']);
        self::assertSame('old',file_get_contents($this->root.'/'.self::FILE));
        self::assertDirectoryDoesNotExist($this->root.'/writable');
        $id=$installer->install($this->base,$this->target,'1.0.0','1.0.1');
        self::assertSame('new',file_get_contents($this->root.'/'.self::FILE));
        self::assertSame('1.0.1',file_get_contents($this->root.'/VERSION'));
        self::assertSame('private',file_get_contents($this->root.'/.env'));
        self::assertSame('personal',file_get_contents($this->root.'/app/MyCrudConfig/Domain/choice.json'));
        self::assertSame('generated',file_get_contents($this->root.'/app/Models/FilmModel.php'));
        $process=proc_open([PHP_BINARY,$this->root.'/writable/updates/installer/recover.php',$id],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        self::assertSame(0,proc_close($process),$out.$error);
        self::assertSame('old',file_get_contents($this->root.'/'.self::FILE));
        self::assertSame('1.0.0',file_get_contents($this->root.'/VERSION'));
        self::assertFileDoesNotExist($this->root.'/app/Commands/MyCrudNew.php');
    }
    public function testConflictAbortsEntireUpdate(): void
    {
        $this->put(self::FILE,'customized');
        try {(new ReleaseInstaller($this->root))->install($this->base,$this->target,'1.0.0','1.0.1');self::fail('Expected conflict');}
        catch(RuntimeException $e){self::assertStringContainsString('locally modified',$e->getMessage());}
        self::assertSame('1.0.0',file_get_contents($this->root.'/VERSION'));
        self::assertSame('customized',file_get_contents($this->root.'/'.self::FILE));
        self::assertFileDoesNotExist($this->root.'/app/Commands/MyCrudNew.php');
    }
    public function testNewFileCollisionIsNotOverwritten(): void
    {
        $this->put('app/Commands/MyCrudNew.php','local code');
        self::assertNotEmpty((new ReleaseInstaller($this->root))->plan($this->base,$this->target,'1.0.0','1.0.1')['conflicts']);
    }
    public function testLocalEditsAfterInstallationBlockRollbackBeforeAnyWrites(): void
    {
        $i=new ReleaseInstaller($this->root);$id=$i->install($this->base,$this->target,'1.0.0','1.0.1');
        $this->put(self::FILE,'later edits');
        try {$i->rollback($id);self::fail('Expected conflict');}
        catch(RuntimeException $e){self::assertStringContainsString('later edits',$e->getMessage());}
        self::assertSame('1.0.1',file_get_contents($this->root.'/VERSION'));
        self::assertSame('later edits',file_get_contents($this->root.'/'.self::FILE));
    }
    public function testRemovedManagedFileCanBeRestored(): void
    {
        $target=$this->zip('1.0.1',[]);$i=new ReleaseInstaller($this->root);
        $id=$i->install($this->base,$target,'1.0.0','1.0.1');
        self::assertFileDoesNotExist($this->root.'/'.self::FILE);
        $i->rollback($id);self::assertSame('old',file_get_contents($this->root.'/'.self::FILE));
    }
    public function testUnsupportedRuntimeAndDependencyChangesBlockPlan(): void
    {
        foreach(['composer.json','composer.lock','app/Config/Routes.php','public/index.php','app/Models/FilmModel.php'] as $path){
            $target=$this->zip('1.0.1',[self::FILE=>'new',$path=>'changed']);
            self::assertNotEmpty((new ReleaseInstaller($this->root))->plan($this->base,$target,'1.0.0','1.0.1')['conflicts'],$path);
        }
    }
    public function testUnsafeArchivePathsAndSymlinksAreRejected(): void
    {
        foreach(['../escape.php','/absolute.php','bad\\path.php'] as $path){
            $zip=$this->zip('1.0.1',[$path=>'bad']);
            try {(new ReleaseInstaller($this->root))->plan($this->base,$zip,'1.0.0','1.0.1');self::fail($path);}
            catch(RuntimeException $e){self::assertStringContainsString('archive path',$e->getMessage());}
        }
        $zip=$this->zip('1.0.1',[self::FILE=>'target']);$z=new ZipArchive();$z->open($zip);$z->setExternalAttributesName('repo/'.self::FILE,ZipArchive::OPSYS_UNIX,0120777<<16);$z->close();
        $this->expectException(RuntimeException::class);
        (new ReleaseInstaller($this->root))->plan($this->base,$zip,'1.0.0','1.0.1');
    }
    public function testSymlinkTargetIsRejected(): void
    {
        unlink($this->root.'/'.self::FILE);symlink($this->root.'/.env',$this->root.'/'.self::FILE);
        $this->expectException(RuntimeException::class);
        (new ReleaseInstaller($this->root))->plan($this->base,$this->target,'1.0.0','1.0.1');
    }
    public function testMismatchedArchiveVersionIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new ReleaseInstaller($this->root))->plan($this->base,$this->target,'1.0.0','1.0.2');
    }
    public function testInterruptedUpdateRequiresRecoveryAndAcceptsPartiallyRestoredFiles(): void
    {
        $i=new ReleaseInstaller($this->root);$id=$i->install($this->base,$this->target,'1.0.0','1.0.1');
        $path=$this->root.'/writable/updates/installer/'.$id.'.json';$data=json_decode(file_get_contents($path),true);$data['status']='applying';file_put_contents($path,json_encode($data));
        $this->put(self::FILE,'old');
        try{$i->install($this->base,$this->target,'1.0.0','1.0.1');self::fail('Expected recovery block');}
        catch(RuntimeException $e){self::assertStringContainsString('Interrupted update',$e->getMessage());}
        $i->rollback($id);self::assertSame('1.0.0',file_get_contents($this->root.'/VERSION'));
    }

    public function testConcurrentInstallIsRejected(): void
    {
        mkdir($this->root.'/writable/updates/installer',0700,true);
        $lock=fopen($this->root.'/writable/updates/installer/.lock','c');flock($lock,LOCK_EX);
        try {
            try {(new ReleaseInstaller($this->root))->install($this->base,$this->target,'1.0.0','1.0.1');self::fail('Expected lock rejection');}
            catch(RuntimeException $e){self::assertStringContainsString('Another update',$e->getMessage());}
            self::assertSame('old',file_get_contents($this->root.'/'.self::FILE));
        } finally {fclose($lock);}
    }
    public function testUnchangedUpstreamManagedFilesKeepLocalEdits(): void
    {
        $this->put(self::FILE,'custom local');
        $target=$this->zip('1.0.1',[self::FILE=>'old']);
        $i=new ReleaseInstaller($this->root);$id=$i->install($this->base,$target,'1.0.0','1.0.1');
        self::assertSame('custom local',file_get_contents($this->root.'/'.self::FILE));
        $i->rollback($id);self::assertSame('custom local',file_get_contents($this->root.'/'.self::FILE));
    }
}
