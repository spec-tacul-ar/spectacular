<x-layout.docs title="Features">
    <article class="prose">
        <h1>Features</h1>

        <p>A feature groups related requirements under a capability. In Restaurant Orders, the <strong>Orders</strong> feature brings together taking an order, starting it in the kitchen and cancelling it.</p>

        <p>Group these rules together even if different teams build the waiter and kitchen screens. When you ask an agent to review Orders, it can check how a change on one screen affects the other.</p>

        <h2 id="fields">Fields</h2>

        <h3>Name</h3>

        <p>A heading for this group of requirements.</p>
        
        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>User Authentication</x-docs.example>
                <x-docs.example>Billing</x-docs.example>
                <x-docs.example>Notifications</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Stuff</x-docs.example>
                <x-docs.example>Phase 2</x-docs.example>
                <x-docs.example>UI Changes</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h3>Summary</h3>
        
        <p>A heading for this group of requirements. This is a good place to add information about motivation, high-level implementation details, and anything that's explicitly out of scope.</p>
        
        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>Team collaboration allows project owners, editors, and viewers to work from the same living specification so decisions, questions, and delivery context do not fragment across chat, tickets, and documents.</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Lets people invite users.</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>
    </article>

    <x-docs.next-link href="/docs/requirements">Requirements</x-docs.next-link>
</x-layout.docs>
