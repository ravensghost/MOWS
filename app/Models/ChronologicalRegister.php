<?php

namespace App\Models;

use App\Models\Traits\HasChronologicalTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChronologicalRegister extends Model
{
    use HasChronologicalTime;

    protected $table = 'chronological_registers';

    protected $fillable = [
        'user_id',
        'persona_id',
        'distinction_id',
        'register_event_mode',
        'chronicle_text',
        'authorising_user_id',
        'scope_target',
        'is_approved',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
    ];

    /**
     * Return all 20 register event modes grouped into their 4 logical optgroups.
     */
    public static function eventTypeGroups(): array
    {
        return [
            'career' => [
                'label' => lexicon('label_ChronologicalRegisters_GroupCareer', 'Career & Duty'),
                'types' => [
                    'promotion'     => lexicon('label_ChronologicalRegisters_TypePromotion', 'Promotion / Rank Change'),
                    'transfer'      => lexicon('label_ChronologicalRegisters_TypeTransfer', 'Transfer / Reassignment'),
                    'award'         => lexicon('label_ChronologicalRegisters_TypeAward', 'Award / Decoration'),
                    'status_change' => lexicon('label_ChronologicalRegisters_TypeStatusChange', 'Duty Status Change'),
                    'assignment'    => lexicon('label_ChronologicalRegisters_TypeAssignment', 'Mission Assignment'),
                    'commendation'  => lexicon('label_ChronologicalRegisters_TypeCommendation', 'Official Commendation'),
                    'manual_entry'  => lexicon('label_ChronologicalRegisters_TypeManualEntry', 'General / Manual Note'),
                ],
            ],
            'biographical' => [
                'label' => lexicon('label_ChronologicalRegisters_GroupBiographical', 'Biographical History'),
                'types' => [
                    'background' => lexicon('label_ChronologicalRegisters_TypeBackground', 'Early Background'),
                    'academy'    => lexicon('label_ChronologicalRegisters_TypeAcademy', 'Academy / Cadet Record'),
                    'education'  => lexicon('label_ChronologicalRegisters_TypeEducation', 'Education & Qualification'),
                    'training'   => lexicon('label_ChronologicalRegisters_TypeTraining', 'Specialised Training'),
                    'milestone'  => lexicon('label_ChronologicalRegisters_TypeMilestone', 'Major Life / Career Milestone'),
                    'incident'   => lexicon('label_ChronologicalRegisters_TypeIncident', 'Notable Incident / Disciplinary'),
                ],
            ],
            'personal' => [
                'label' => lexicon('label_ChronologicalRegisters_GroupPersonal', 'Personal & Family'),
                'types' => [
                    'family'       => lexicon('label_ChronologicalRegisters_TypeFamily', 'Family Tie / Lineage'),
                    'relationship' => lexicon('label_ChronologicalRegisters_TypeRelationship', 'Personal Relationship / Bond'),
                ],
            ],
            'medical_factional' => [
                'label' => lexicon('label_ChronologicalRegisters_GroupMedicalFactional', 'Medical & Factional'),
                'types' => [
                    'psychological' => lexicon('label_ChronologicalRegisters_TypePsychological', 'Psychological Profile'),
                    'evaluation'    => lexicon('label_ChronologicalRegisters_TypeEvaluation', 'Command / Medical Evaluation'),
                    'physicals'     => lexicon('label_ChronologicalRegisters_TypePhysicals', 'Physical / Medical Record'),
                    'affiliation'   => lexicon('label_ChronologicalRegisters_TypeAffiliation', 'Group / Organisation Affiliation'),
                    'faction'       => lexicon('label_ChronologicalRegisters_TypeFaction', 'Faction Standing / Allegiance'),
                ],
            ],
        ];
    }

    /**
     * Return a flat array of all 20 valid register_event_mode keys.
     */
    public static function allEventTypes(): array
    {
        return [
            'promotion',
            'transfer',
            'award',
            'status_change',
            'manual_entry',
            'background',
            'academy',
            'education',
            'training',
            'assignment',
            'commendation',
            'milestone',
            'incident',
            'family',
            'relationship',
            'psychological',
            'evaluation',
            'physicals',
            'affiliation',
            'faction',
        ];
    }

    public function distinction(): BelongsTo
    {
        return $this->belongsTo(Distinction::class, 'distinction_id');
    }

    public function award(): BelongsTo
    {
        return $this->distinction();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function character(): BelongsTo
    {
        return $this->persona();
    }

    public function authorisingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorising_user_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->authorisingUser();
    }
}