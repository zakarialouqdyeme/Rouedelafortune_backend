<?php

namespace App\Services;

final class ExcelXmlWriter
{
    private array $names=[];
    public function __construct(private $output){}
    public function begin():void{$this->write('<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Styles><Style ss:ID="Header"><Font ss:Bold="1"/><Interior ss:Color="#DDEBF7" ss:Pattern="Solid"/><Alignment ss:Vertical="Center" ss:WrapText="1"/></Style><Style ss:ID="Data"><Alignment ss:Vertical="Top" ss:WrapText="1"/></Style></Styles>');}
    public function sheet(string$name,iterable$rows,array$widths=[]):void{$safe=$this->sheetName($name);$this->write('<Worksheet ss:Name="'.$this->xml($safe).'"><Table>');foreach($widths as$width)$this->write('<Column ss:AutoFitWidth="0" ss:Width="'.max(30,min(300,(int)$width)).'"/>');foreach($rows as$index=>$row){$this->write('<Row>');foreach($row as$value)$this->write('<Cell ss:StyleID="'.($index===0?'Header':'Data').'"><Data ss:Type="'.(is_int($value)||is_float($value)?'Number':'String').'">'.$this->xml((string)$value).'</Data></Cell>');$this->write('</Row>');}$this->write('</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><FreezePanes/><FrozenNoSplit/><SplitHorizontal>1</SplitHorizontal><TopRowBottomPane>1</TopRowBottomPane></WorksheetOptions></Worksheet>');}
    public function end():void{$this->write('</Workbook>');}
    public function sheetName(string$name):string{$lower=static fn(string$value):string=>function_exists('mb_strtolower')?mb_strtolower($value):strtolower($value);$name=preg_replace('~[\\\\/?*\[\]:]+~u',' ',trim($name))?:'Feuille';$name=function_exists('mb_substr')?mb_substr($name,0,31):substr($name,0,31);$base=$name;$suffix=2;while(in_array($lower($name),$this->names,true)){$tail=' '.$suffix++;$limit=31-(function_exists('mb_strlen')?mb_strlen($tail):strlen($tail));$name=(function_exists('mb_substr')?mb_substr($base,0,$limit):substr($base,0,$limit)).$tail;}$this->names[]=$lower($name);return$name;}
    private function xml(string$value):string{return htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8');}
    private function write(string$value):void{fwrite($this->output,$value);}
}
