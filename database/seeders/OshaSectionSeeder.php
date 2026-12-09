<?php

namespace Database\Seeders;

use App\Models\OshaCategory;
use App\Models\OshaSection;
use Illuminate\Database\Seeder;

class OshaSectionSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->topics() as $topic) {
            $category = OshaCategory::findOrCreateByName($topic['category']);

            $section = OshaSection::withTrashed()->updateOrCreate(
                ['osha_code' => $topic['osha_code']],
                [
                    'title' => $topic['title'],
                    'osha_category_id' => $category->id,
                    'installation_types' => [$topic['installation_type']],
                    'content' => $topic['content'],
                    'key_takeaways' => $topic['key_takeaways'],
                    'is_active' => true,
                ],
            );

            if ($section->trashed()) {
                $section->restore();
            }
        }
    }

    /**
     * Toolbox talks written for the crew. Each one cites the OSHA construction standard
     * and stays mapped to the installation work named in the topic list.
     *
     * @return list<array{osha_code: string, title: string, category: string, installation_type: string, content: string, key_takeaways: string}>
     */
    private function topics(): array
    {
        return [
            [
                'osha_code' => '1926.1053',
                'title' => 'Portable and Extension Ladders',
                'category' => 'Fall Protection',
                'installation_type' => 'Overhead Doors',
                'key_takeaways' => "Inspect the ladder before climbing\nSet it at a 4-to-1 angle and extend the rails 3 feet above the landing\nKeep three points of contact",
                'content' => <<<'HTML'
<p>Overhead door work puts us on ladders at the opening, the shaft, and the operator. OSHA 1926.1053 covers portable and extension ladders. A competent person looks the ladder over for cracks, bent rails, missing rungs, and bad feet before anyone climbs.</p>
<ul>
<li>Set a straight or extension ladder so the base sits 1 foot out for every 4 feet of height.</li>
<li>When the ladder is the way onto a landing, the side rails must reach at least 3 feet above that landing, and the ladder must be tied off or held.</li>
<li>Face the ladder and keep three points of contact. Carry tools on a belt or hoist them. Do not climb with both hands full.</li>
<li>Do not stand on the top cap or the top step of a stepladder, and do not splice ladders together unless they are built for that.</li>
<li>Keep metal ladders and wet ladders away from live electrical parts.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.501',
                'title' => 'Duty to Have Fall Protection and Leading Edges',
                'category' => 'Fall Protection',
                'installation_type' => 'Overhead Doors',
                'key_takeaways' => "Protect any fall of 6 feet or more\nCover or guard holes and open edges before the work starts\nUse a harness when a guardrail is not in place",
                'content' => <<<'HTML'
<p>OSHA 1926.501 requires fall protection in construction when a worker can fall 6 feet or more. Overhead door openings, mezzanine edges, and the leading edge of a deck are the spots we hit on this work.</p>
<ul>
<li>Unprotected sides and edges get a guardrail, safety net, or personal fall-arrest system before anyone works there.</li>
<li>A hole you can step into is covered and marked, or it is guarded. Do not leave an open shaft while the door is out.</li>
<li>At a leading edge, fall protection goes in before the edge is created, or a fall-protection plan is in use when conventional systems are not feasible.</li>
<li>Inspect the harness, lanyard, and anchor before you tie off. Tie off to an anchor that can hold the load, not to the door track.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.451',
                'title' => 'Scaffolding Safety and Planking Requirements',
                'category' => 'Fall Protection',
                'installation_type' => 'Overhead Doors',
                'key_takeaways' => "A competent person directs the scaffold\nPlank the platform fully and use a proper ladder for access\nDo not climb the frame or overload the deck",
                'content' => <<<'HTML'
<p>When an overhead door opening is too high for a ladder alone, we use a scaffold. OSHA 1926.451 says a competent person supervises how that scaffold is built, moved, and taken down.</p>
<ul>
<li>Platforms are fully planked or decked. Planks extend over the supports and are secured so they cannot slide.</li>
<li>Above 10 feet, the open sides have guardrails. Toeboards go on where tools or material can fall on people below.</li>
<li>Climb the attached ladder or stair. Do not climb the cross-braces.</li>
<li>Footings are sound and level. Do not stack blocks or loose lumber under a leg.</li>
<li>Stay inside the rated load. Do not ride a scaffold that is being rolled unless it is designed for that.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.250',
                'title' => 'General Requirements for Material Storage and Handling',
                'category' => 'Material Handling',
                'installation_type' => 'Heavy Doors',
                'key_takeaways' => "Stack heavy leaves so they cannot tip or slide\nKeep aisles and the door swing clear\nNever store a door where it blocks an exit",
                'content' => <<<'HTML'
<p>A heavy door leaf is a stored material the moment it comes off the truck. OSHA 1926.250 requires materials to be stored so they do not create a hazard from sliding, falling, or collapsing.</p>
<ul>
<li>Set heavy doors on a firm, level surface and block them so they cannot tip. A leaf stored on edge needs chocks on both sides.</li>
<li>Keep stacks stable, interlocked where they can be, and inside the safe height for that material.</li>
<li>Aisles, passageways, and the path of the door swing stay clear. Do not leave a leaf across an exit.</li>
<li>Do not pile hardware, crates, or extra leaves on a scaffold or a runway past what it is built to hold.</li>
<li>Use enough people or the right equipment to move the leaf. Do not drag it across a sloped floor.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.251',
                'title' => 'Rigging Equipment for Material Handling',
                'category' => 'Material Handling',
                'installation_type' => 'Heavy Doors',
                'key_takeaways' => "Inspect slings and hardware before every pick\nStay under the rated capacity and pad sharp edges\nKeep everyone clear of a suspended door",
                'content' => <<<'HTML'
<p>Setting a heavy door means a pick. OSHA 1926.251 covers the slings, shackles, and hooks we use to handle that material.</p>
<ul>
<li>A competent person inspects the rigging each day before it is used, and again if it is hit or shocked. Damaged slings come out of service.</li>
<li>Do not load a sling past its rated capacity. The tag stays readable.</li>
<li>Pad slings where they bear on the sharp edge of a door, a frame, or a corner. A cut sling fails without warning.</li>
<li>Do not shorten a sling with a knot, a bolt, or a kink. Hooks used for the pick close with a latch when the hardware calls for one.</li>
<li>No one stands under the load. Guide the leaf with a tag line, not with a hand on the sling.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.300',
                'title' => 'Hand and Power Tools, Guards and Safe Operation',
                'category' => 'Tools & Equipment',
                'installation_type' => 'Doors',
                'key_takeaways' => "Use the tool the job calls for, with its guard on\nUnplug or lock out the tool before you change a blade or bit\nTake a damaged tool out of the work",
                'content' => <<<'HTML'
<p>Door installation runs on drills, saws, grinders, and hand tools. OSHA 1926.300 requires those tools to be kept in safe condition and used the way they were built to be used.</p>
<ul>
<li>Guards stay on. Do not wedge a guard open or run a saw, grinder, or similar tool with the guard removed.</li>
<li>Disconnect the power, or pull the battery, before you change a blade, bit, or wheel.</li>
<li>Pick the tool that fits the work. A wrench is not a hammer, and a dull bit is how a drill grabs.</li>
<li>Point the tool away from other people. Keep cords and blades clear of the door as it moves.</li>
<li>A cracked handle, a missing guard, or a tool that sparks or smells hot comes off the job until it is repaired.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.302',
                'title' => 'Power-Operated Hand Tools, Pneumatic, Electric, and Powder-Actuated',
                'category' => 'Tools & Equipment',
                'installation_type' => 'Doors',
                'key_takeaways' => "Clip pneumatic hoses so they cannot whip\nUse grounded or double-insulated electric tools\nOnly a trained person fires a powder-actuated tool",
                'content' => <<<'HTML'
<p>OSHA 1926.302 covers the powered hand tools we use to hang and anchor doors: pneumatic nailers, electric drills and saws, and powder-actuated fasteners.</p>
<ul>
<li>Pneumatic tools get a clip or retainer so the hose cannot blow off and whip. Do not use compressed air to blow dust off clothing or skin.</li>
<li>Electric tools are grounded or double-insulated, and they are used with a GFCI on a construction site. A frayed cord comes out of service.</li>
<li>Powder-actuated tools are used only by employees who have been trained on that tool. Load it only when you are ready to fire, and keep the muzzle against the work.</li>
<li>Do not drive a fastener into a material the pin will pass straight through, or into a hole that is already there.</li>
<li>Unload the tool before you set it down or leave the opening.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.404',
                'title' => 'Electrical Safety, GFCIs, and Extension Cords',
                'category' => 'Electrical Safety',
                'installation_type' => 'Overhead Doors',
                'key_takeaways' => "Plug temporary power into a GFCI\nUse a hard-service cord with the ground pin in place\nKeep cords out of the door path and out of standing water",
                'content' => <<<'HTML'
<p>Overhead door operators and our temporary power sit under OSHA 1926.404. Cord sets and receptacles used for construction, and receptacles that are not part of the permanent wiring, need ground-fault protection.</p>
<ul>
<li>Plug tools and the temporary operator feed into a GFCI. Test the GFCI before you start.</li>
<li>Extension cords are the hard-service type, three-wire, with the grounding pin in place. A nick, a crushed jacket, or a taped repair takes the cord out of service.</li>
<li>Do not run a cord through a doorway where the door can close on it, unless the cord is protected. Do not lay a connection in standing water.</li>
<li>A cord is not a substitute for fixed wiring. Do not daisy-chain cords to reach the opening when a proper feed is the right answer.</li>
<li>Lock out or disconnect the operator before you work on the wiring, the limits, or the photo eyes.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.102',
                'title' => 'Eye and Face Protection for Cutting, Grinding, and Anchoring',
                'category' => 'Personal Protective Equipment (PPE)',
                'installation_type' => 'Doors',
                'key_takeaways' => "Wear safety glasses with side shields for cutting, grinding, and anchoring\nAdd a face shield over the glasses when you grind\nReplace a lens you cannot see through",
                'content' => <<<'HTML'
<p>Cutting a frame, grinding a weld, and shooting anchors throw particles at the face. OSHA 1926.102 requires eye or face protection wherever that exposure exists.</p>
<ul>
<li>Safety glasses with side shields are the minimum for cutting, drilling, grinding, and powder-actuated anchoring.</li>
<li>Grinding and cutting that throws a heavy spark or a large chip gets a face shield worn over the safety glasses, not instead of them.</li>
<li>A shaded lens is for the welding and cutting light it is rated for. Clear glasses are not a welding lens.</li>
<li>Keep the lenses clean. A scratched or pitted lens gets replaced.</li>
<li>Call out before you start a grinder so the person beside the opening can turn away or put glasses on.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.95',
                'title' => 'Personal Protective Equipment and Pinch and Crush Hazards',
                'category' => 'Personal Protective Equipment (PPE)',
                'installation_type' => 'Heavy Doors',
                'key_takeaways' => "Wear the PPE the hazard calls for\nKeep hands and feet out of the pinch point while the leaf is set\nNever hold a closing edge to guide a heavy door",
                'content' => <<<'HTML'
<p>OSHA 1926.95 requires protective equipment wherever the work can injure an employee, and the employer provides that equipment. On a heavy door, the injury we are preventing is a pinch or a crush at the edge, the hinge, the track, and the floor.</p>
<ul>
<li>Hard hat, safety glasses, gloves, and safety-toe footwear stay on while the leaf is moved and set. Wear the extra gear the site or the chemical calls for.</li>
<li>Hands stay on the designated holds. Do not put a hand between the leaf and the frame, or between the leaf and the floor, while it is moving.</li>
<li>Feet stay clear of the setting point. A heavy door that shifts will not stop for a boot.</li>
<li>One person calls the move. Everyone else stays out of the swing until that person says it is set and blocked.</li>
<li>If the PPE is damaged, or it does not fit, get a replacement before the pick. Do not start the set without it.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.25',
                'title' => 'Jobsite Housekeeping and Clear Work Zones',
                'category' => 'Site Safety & Housekeeping',
                'installation_type' => 'Doors',
                'key_takeaways' => "Clear the swing and the walkway before the door moves\nPick up scrap, cutoff, and packing as you go\nBend or pull protruding nails",
                'content' => <<<'HTML'
<p>OSHA 1926.25 requires the work area, passageways, and stairs to be kept clear of scrap and debris. A door crew creates that scrap: packing, cutoff, shims, and hardware boxes.</p>
<ul>
<li>Before the door swings or the leaf is lifted, clear the floor for the full travel of the door and for the path you will step back on.</li>
<li>Remove scrap regularly during the day, not only at the end. Put combustible waste in the container the site provides.</li>
<li>Pull or bend nails and screws that stick out of forms, crates, or the opening.</li>
<li>Keep cords, tools, and the door packing out of the aisle other trades are using.</li>
<li>If the opening is wet, muddy, or icy, deal with the footing before you carry a leaf through it.</li>
</ul>
HTML,
            ],
            [
                'osha_code' => '1926.59',
                'title' => 'Hazard Communication and SDS Sheets for Adhesives, Sealants, and Lubricants',
                'category' => 'Hazard Communication',
                'installation_type' => 'Doors',
                'key_takeaways' => "Read the label and the SDS before you open the can\nDo not use a chemical that has no label\nKnow where the SDS binder is on this job",
                'content' => <<<'HTML'
<p>OSHA 1926.59 points construction work to the hazard communication standard, 1910.1200. The adhesives, foam, sealants, solvents, and operator lubricants on a door job are hazardous chemicals under that rule.</p>
<ul>
<li>Every container we use has a label that names the product and warns of the hazard. Do not use a bottle or a can that has no label.</li>
<li>The safety data sheet is on the job before we use the product. Know where that binder or file is, and read the SDS for the product in your hand.</li>
<li>The SDS tells you the ventilation, the gloves, the eye protection, and what to do if it gets on skin or in an eye. Follow that, not a guess.</li>
<li>Keep the lid on when you are not applying it. Do not pour a chemical into a drink cup or an unlabeled jar.</li>
<li>If you bring a new product to the opening, the SDS comes with it and the crew hears what it can do before anyone opens it.</li>
</ul>
HTML,
            ],
        ];
    }
}
