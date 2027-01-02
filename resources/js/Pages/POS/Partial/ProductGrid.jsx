import React from "react";
import {
    Box,
    Breadcrumbs,
    Divider,
    Grid,
    Typography,
    Link as MuiLink,
} from "@mui/material";
import { IconFolder, IconFolderOpen, IconHome } from "@tabler/icons-react";

import ProductItem from "./ProductItem";
import CollectionItem from "./CollectionItem";
import POSBottomBar from "./POSBottomBar";
import SaleTemplateItem from "../SaleTemplate/SaleTemplateItems";

/**
 * The product discovery area of the POS: group items, breadcrumb, child
 * categories, product tiles and collections.
 *
 * Shared by the grid layout (POS.jsx) and the "Browse products" dialog of the
 * table layout, so both render exactly the same tiles.
 *
 * All state is owned by the caller (POS.jsx) - this component only renders it.
 */
export default function ProductGrid({
    products,
    dataProducts,
    setDataProducts,
    templates,
    setTemplates,
    viewMode,
    selectedCollection,
    selectedChildCategories,
    setSelectedCollection,
    setSelectedChildCategories,
    tabValue,
    setTabValue,
    all_collections,
    categories,
    onCollectionClick,
    onViewModeChange,
    showBottomBar = true,
    drawerWidth,
    embedded = false,
}) {
    return (
        <Grid container spacing={1} sx={{ mb: embedded ? 0 : 8 }}>
            <SaleTemplateItem templates={templates} setTemplates={setTemplates} />

            {/* Breadcrumb Navigation */}
            {viewMode === 'products' && selectedCollection && (
                <Grid size={12} sx={{ mb: 2 }}>
                    <Breadcrumbs separator="/" sx={{ display: 'flex', alignItems: 'center', gap: 0.5 }}>
                        <MuiLink
                            component="button"
                            variant="body2"
                            onClick={(e) => {
                                e.preventDefault();
                                setSelectedCollection(null);
                                setSelectedChildCategories([]);
                                if (tabValue === 0) {
                                    setDataProducts(products);
                                }
                            }}
                            sx={{ cursor: 'pointer', color: 'primary.main', display: 'flex', alignItems: 'center', gap: 0.5 }}
                        >
                            <IconHome size={18} stroke={1.8} />
                            Home
                        </MuiLink>
                        {selectedCollection.parent_id && (
                            <MuiLink
                                component="button"
                                variant="body2"
                                onClick={(e) => {
                                    e.preventDefault();
                                    const parentCollection = all_collections?.find(c => c.id === selectedCollection.parent_id);
                                    if (parentCollection) {
                                        onCollectionClick(parentCollection);
                                    }
                                }}
                                sx={{ cursor: 'pointer', color: 'primary.main', display: 'flex', alignItems: 'center', gap: 0.5 }}
                            >
                                <IconFolder size={18} stroke={1.8} />
                                {all_collections?.find(c => c.id === selectedCollection.parent_id)?.name}
                            </MuiLink>
                        )}
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.5, color: 'text.primary', fontWeight: 'bold' }}>
                            <IconFolderOpen size={18} stroke={1.8} />
                            {selectedCollection.name}
                        </Box>
                    </Breadcrumbs>
                </Grid>
            )}

            {viewMode === 'products' && (
                <>
                    {/* Display child categories if parent is selected */}
                    {selectedChildCategories && selectedChildCategories.length > 0 && (
                        <>
                            <Grid size={12} sx={{ mb: 2 }}>
                                <Typography variant="subtitle2" color="text.secondary" sx={{ fontWeight: 'bold' }}>
                                    Subcategories
                                </Typography>
                            </Grid>
                            {selectedChildCategories.map((child) => (
                                <Grid
                                    key={child.id}
                                    size={{ xs: 6, sm: 4, md: 3, lg: 2 }}
                                    sx={{ p: 1 }}
                                >
                                    <CollectionItem
                                        collection={child}
                                        onClick={onCollectionClick}
                                        hasChildren={child.children && child.children.length > 0}
                                    />
                                </Grid>
                            ))}
                            <Grid size={12} sx={{ my: 2 }}>
                                <Divider />
                            </Grid>
                        </>
                    )}

                    {/* Display products */}
                    <Grid size={12}>
                        <Box
                            sx={{
                                display: 'grid',
                                gridTemplateColumns: 'repeat(auto-fill, minmax(150px, 1fr))',
                                gap: 1,
                            }}
                        >
                            {dataProducts?.map((product) => (
                                <ProductItem
                                    key={`${product.id}-${product.batch_id ?? product.batch_number}`}
                                    product={product}
                                />
                            ))}
                        </Box>
                    </Grid>
                </>
            )}

            {/* Collections Grid - Displayed below featured items (Tab 0) when no specific collection is selected */}
            {tabValue === 0 && !selectedCollection && (
                <>
                    <Grid size={12} sx={{ mt: 4, mb: 2 }}>
                        <Divider textAlign="left">
                            <Typography variant="h6" color="text.secondary">
                                Collections
                            </Typography>
                        </Divider>
                    </Grid>
                    {all_collections?.map((collection) => (
                        <Grid
                            key={collection.id}
                            size={{ xs: 6, sm: 4, md: 3, lg: 2 }}
                            sx={{ p: 1 }}
                        >
                            <CollectionItem
                                collection={collection}
                                onClick={onCollectionClick}
                                hasChildren={collection.children && collection.children.length > 0}
                            />
                        </Grid>
                    ))}
                </>
            )}

            {showBottomBar && (
                <POSBottomBar
                    drawerWidth={drawerWidth}
                    categories={categories}
                    setProducts={setDataProducts}
                    setTemplates={setTemplates}
                    onViewModeChange={onViewModeChange}
                    tabValue={tabValue}
                    onTabChange={setTabValue}
                />
            )}
        </Grid>
    );
}
