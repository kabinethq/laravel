<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\DatePicker;
use Kabinet\Form\DateTimePicker;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Infolist\DateEntry;
use Kabinet\Infolist\Infolist;
use Kabinet\Resource;
use Kabinet\Table\DateColumn;
use Kabinet\Table\DateRangeFilter;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

final class MeetingResource extends Resource
{
    public const MODEL = Meeting::class;
    public const NAME = 'meetings';
    public const LABEL = 'Meetings';

    public function form(): Form
    {
        return Form::make([TextInput::make('title')->required(), DatePicker::make('day'), DateTimePicker::make('starts_at')]);
    }

    public function table(): Table
    {
        return Table::make()
            ->columns([TextColumn::make('title')->sortable(), DateColumn::make('day'), DateColumn::make('starts_at')->time(), DateColumn::make('created_at')->time()])
            ->filters([DateRangeFilter::make('day'), DateRangeFilter::make('starts_at')->time(), DateRangeFilter::make('created_at')]);
    }

    public function infolist(): Infolist
    {
        return Infolist::make([DateEntry::make('day'), DateEntry::make('starts_at')->time()]);
    }
}
