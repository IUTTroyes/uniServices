<template>
  <div class="min-w-0 max-md:[&_.grid>*]:min-w-0 max-md:[&_.card-body]:min-w-0
              max-md:[&_.card-header]:flex-col max-md:[&_.card-header]:items-stretch max-md:[&_.card-header]:gap-3
              max-md:[&_.card-header>:last-child]:flex-wrap max-md:[&_.card-header>:last-child]:max-w-full
              max-md:[&_.card-header>:last-child>.flex]:flex-wrap max-md:[&_.card-header>:last-child>.flex]:max-w-full
              max-md:[&_.card-header>:last-child:empty]:hidden max-md:[&_.p-paginator]:flex-wrap
              max-md:[&_.p-datatable-table-container]:max-w-full max-md:[&_.p-datatable-table-container]:overflow-x-auto">
    <slot />
  </div>
</template>
