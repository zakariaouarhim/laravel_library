<?php

namespace App\View\Components;

use Illuminate\View\Component;

class BookCarousel extends Component
{
    /**
     * Create a new component instance.
     *
     * @return void
     */
    public $books;
    public $title;
    public $link;
    public $priority;

    // Define what data the component accepts. $link is where the title points
    // (null = plain text), and $priority eager-loads this carousel's first
    // covers (set on the homepage's first carousel only, whose first cover is
    // the LCP element). Both must stay optional: moredetail2.blade.php renders
    // four of these without either.
    public function __construct($books, $title, $link = null, $priority = false)
    {
        $this->books    = $books;
        $this->title    = $title;
        $this->link     = $link;
        $this->priority = $priority;
    }
    

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.book-carousel');
    }
}
